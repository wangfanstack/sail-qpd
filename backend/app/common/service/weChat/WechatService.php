<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/31
 * Time: 9:12
 */

namespace app\common\service\weChat;

use EasyWeChat\Factory;
use EasyWeChat\OfficialAccount\Application;
use support\Redis;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class WechatService
{
    /**
     * @return Application
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function officialAccount()
    {
        $sysConfig = sysConfig('wxmp');
        $config = [
            'app_id' => $sysConfig['wxmp_appID'],
            'secret' => $sysConfig['wxmp_appSecret'],
        ];

        $app = Factory::officialAccount($config);
        // 重新绑定缓存实例
        $app->rebind('cache', new RedisAdapter(Redis::connection()->client()));
        return $app;
    }

    /**
     * 微信支付
     * @return \EasyWeChat\Payment\Application
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function pay()
    {
        $sysConfig = sysConfig('wechatPay');
        $domain = trim(sysConfig('basics', 'domain'), '/');
        $config = [
            // 必要配置
            'app_id' => $sysConfig['wechatPay_appId'],
            'mch_id' => $sysConfig['wechatPay_mchId'],
            'key' => $sysConfig['wechatPay_key'], // API v2 密钥 (注意: 是v2密钥 是v2密钥 是v2密钥)
            // 如需使用敏感接口（如退款、发送红包等）需要配置 API 证书路径(登录商户平台下载 API 证书)
            // 兼容两种填法：配置为绝对路径(以 / 开头且文件存在)时直接使用，否则按相对项目根路径拼接
            'cert_path' => $this->resolveCertPath($sysConfig['wechatPay_certPath'] ?? ''),
            'key_path'  => $this->resolveCertPath($sysConfig['wechatPay_keyPath'] ?? ''),
            // 显式指定 TLS 服务器证书校验的 CA 文件（与支付宝 pickTlsCaFile 同逻辑）。
            // 部分容器环境的 PHP curl 默认找不到系统 CA，导致退款接口 SSL 握手失败并表现为 Connection refused，
            // 显式指定后可正常建立双向证书连接。
            'verify' => $this->pickTlsCaFile(),
            'notify_url' => $domain . '/' . route('apiWeChatPaymentNotify'),     // 你也可以在下单时单独设置来想覆盖它
        ];
        setErrLog(json_encode($config));
        $app = Factory::payment($config);
        // 重新绑定缓存实例
        $app->rebind('cache', new RedisAdapter(Redis::connection()->client()));
        return $app;
    }

    /**
     * 解析证书路径：
     * - 若已是位于项目根目录下的绝对路径（以 base_path() 开头），原样返回；
     * - 否则一律视为相对项目根的路径，用 base_path() 拼接。
     * 不依赖 is_file() 探测，避免 open_basedir 限制下探测失败导致异常。
     */
    private function resolveCertPath(string $path): string
    {
        if ($path === '') {
            return $path;
        }
        $root = base_path();
        if (str_starts_with($path, $root)) {
            return $path;
        }
        return $root . '/' . ltrim($path, '/');
    }

    /**
     * 选择用于 TLS 服务器证书链校验的 CA 文件（逻辑与支付宝 AlipayService::pickTlsCaFile 保持一致）。
     * 部分容器环境 PHP curl 默认找不到系统 CA，需显式指定，否则退款等双向证书接口 SSL 握手失败。
     * 优先级：系统 CA 库 > PHP openssl.cafile > null（交由 PHP 走默认）。
     */
    private function pickTlsCaFile(): ?string
    {
        $candidates = [
            '/etc/ssl/certs/ca-certificates.crt',   // Debian/Ubuntu/CentOS
            '/etc/pki/tls/certs/ca-bundle.crt',     // RHEL/Fedora/CentOS
            '/etc/pki/tls/cacert.pem',              // RHEL 旧版
            '/etc/ssl/ca-bundle.pem',               // SUSE/openSUSE
            '/usr/local/etc/openssl/cert.pem',      // macOS Homebrew
            '/etc/ssl/cert.pem',                    // macOS
        ];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                return $file;
            }
        }
        $iniCa = (string)ini_get('openssl.cafile');
        if ($iniCa !== '' && is_file($iniCa) && is_readable($iniCa)) {
            return $iniCa;
        }
        return null;
    }

}