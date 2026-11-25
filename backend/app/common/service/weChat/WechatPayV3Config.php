<?php

namespace app\common\service\weChat;

use think\facade\Cache;

/**
 * 微信支付 V3 配置构建器
 * 负责从数据库/缓存中读取V3配置，构建官方SDK所需的配置数组
 * 
 * V2→V3 配置映射关系：
 * - wechatPay_apiV3Key  ← 新增（替代V2的 wechatPay_key）
 * - wechatPay_mchSerialNo ← 新增（商户证书序列号）
 * - wechatPay_privateKey ← 新增（替代V2的 certPath/keyPath）
 * - wechatPay_notifyUrlV3 ← 新增（V3独立回调URL）
 * - wechatPay_useV3 ← 新增（V2/V3灰度开关）
 * 
 * V2 保留字段（公众号/小程序仍使用）：
 * - wechatPay_appId, wechatPay_mchId, wechatPay_key
 * - wechatPay_certPath, wechatPay_keyPath
 */
class WechatPayV3Config
{
    /**
     * 构建V3支付SDK配置数组
     * 
     * @param array  $wechatPayConfig  sysConfig('wechatPay') 返回的配置数组
     * @param string $platformCertPath 平台证书存储路径（可选，留空则自动下载）
     * @return array
     */
    public static function build(array $wechatPayConfig, string $platformCertPath = ''): array
    {
        // 商户私钥：从配置中读取内容，或从文件中读取
        $privateKey = self::resolvePrivateKey($wechatPayConfig);

        // 平台证书路径（留空则由SDK自动下载管理）
        $platformCert = $platformCertPath ?: runtime_path('wechat_pay_platform_cert.pem');

        return [
            // 商户信息
            'mchid'              => $wechatPayConfig['wechatPay_mchId'] ?? '',
            'appid'              => $wechatPayConfig['wechatPay_appId'] ?? '',

            // API V3 密钥
            'apiV3Key'           => $wechatPayConfig['wechatPay_apiV3Key'] ?? '',

            // 商户私钥（RSA PEM格式内容）
            'merchantPrivateKey' => $privateKey,

            // 商户证书序列号
            'merchantSerialNumber' => $wechatPayConfig['wechatPay_mchSerialNo'] ?? '',

            // 平台证书（可为文件路径，或留空由SDK自动获取）
            'wechatPayCertificate' => $platformCert,

            // V3支付回调URL（独立于V2）
            'notifyUrl'          => $wechatPayConfig['wechatPay_notifyUrlV3'] ?? '',

            // 双通道灰度开关（0=V2, 1=V3）
            'useV3'              => (int)($wechatPayConfig['wechatPay_useV3'] ?? 0),
        ];
    }

    /**
     * 解析商户私钥内容
     * 优先从配置字符串读取，若为空则尝试从V2证书路径读取
     * 
     * @param array $config
     * @return string
     * @throws \RuntimeException
     */
    protected static function resolvePrivateKey(array $config): string
    {
        // 优先使用V3配置的私钥内容
        if (!empty($config['wechatPay_privateKey'])) {
            $key = $config['wechatPay_privateKey'];
            // 确保PEM格式完整（两侧包含BEGIN/END标记）
            if (strpos($key, '-----BEGIN') === false) {
                $key = "-----BEGIN PRIVATE KEY-----\n"
                     . chunk_split($key, 64, "\n")
                     . "-----END PRIVATE KEY-----";
            }
            return $key;
        }

        // 降级：从V2证书路径读取私钥文件
        $keyPath = $config['wechatPay_keyPath'] ?? '';
        if ($keyPath && file_exists($keyPath)) {
            return file_get_contents($keyPath);
        }

        throw new \RuntimeException('无法加载商户私钥：wechatPay_privateKey 未配置且 keyPath 文件不可读');
    }

    /**
     * 获取当前是否使用V3模式
     * 
     * @param array $wechatPayConfig
     * @return bool
     */
    public static function isV3Mode(array $wechatPayConfig): bool
    {
        return !empty($wechatPayConfig['wechatPay_useV3'])
            && (int)$wechatPayConfig['wechatPay_useV3'] === 1;
    }

    /**
     * 验证V3配置完整性
     * 
     * @param array $config   build() 返回的配置数组
     * @return array   ['valid' => bool, 'missing' => string[]]
     */
    public static function validate(array $config): array
    {
        $required = [
            'mchid'               => '商户号(mchid)',
            'appid'               => 'AppID',
            'apiV3Key'            => 'APIv3密钥',
            'merchantPrivateKey'  => '商户私钥',
            'merchantSerialNumber' => '商户证书序列号',
        ];

        $missing = [];
        foreach ($required as $key => $label) {
            if (empty($config[$key])) {
                $missing[] = $label;
            }
        }

        return [
            'valid'   => empty($missing),
            'missing' => $missing,
        ];
    }
}
