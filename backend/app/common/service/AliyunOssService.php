<?php

namespace app\common\service;

use support\Log;
use support\Redis;

/**
 * 阿里云 OSS 服务端上传（VOD 首帧封面转存等场景）
 *
 * 说明：
 *  - 项目未引入 OSS PHP SDK，此处按 OSS V1 签名（HMAC-SHA1 + Authorization: OSS）直接 PUT；
 *    OSS 仅支持整对象 PUT（本项目封面图仅几十~几百 KB，无需分片）。
 *  - 凭证优先取「与前端 STS 直传同一个 RAM 角色」的临时凭证（AliyunStsService::makeStsCredentials），
 *    权限范围与前端上传完全一致，免额外授权；获取失败时回退主账号 AK/SK（sysConfig oss）。
 *  - 返回的 objectKey 为 bucket 内相对路径；对外展示统一走 ossFullUrl()（CDN 优先）。
 */
class AliyunOssService
{
    /** STS 临时凭证缓存键（仅本服务使用，避免与 AliyunStsService 的 area 级缓存互相覆盖） */
    private const STS_CACHE_KEY = 'aliyun_sts_credential_for_server_upload';

    private array $config;

    /**
     * @throws \RuntimeException OSS 基础配置缺失时抛出
     */
    public function __construct()
    {
        $oss = sysConfig('oss');
        $this->config = [
            'bucket'      => (string)($oss['aliyun_bucket'] ?? ''),
            'region'      => (string)($oss['aliyun_oss_region'] ?? ''),
            'bucket_path' => trim((string)($oss['aliyun_bucket_path'] ?? ''), '/'),
            'ak'          => (string)($oss['aliyun_accessKeyId'] ?? ''),
            'sk'          => (string)($oss['aliyun_accessKeySecret'] ?? ''),
        ];
        if ($this->config['bucket'] === '' || $this->config['region'] === '') {
            throw new \RuntimeException('OSS 未配置（sysConfig oss.aliyun_bucket / aliyun_oss_region）');
        }
    }

    /**
     * 拼接 bucket 内相对路径（自动带上 aliyun_bucket_path 根前缀）
     *
     * @param string $dir  子目录，如 course_cover
     * @param string $name 文件名，如 xxx.jpg
     */
    public function buildObject(string $dir, string $name): string
    {
        $parts = array_filter([
            $this->config['bucket_path'],
            trim($dir, '/'),
            ltrim($name, '/'),
        ], static fn($v) => $v !== '');
        return implode('/', $parts);
    }

    /**
     * 上传内容到 OSS
     *
     * @param string $object      bucket 内相对路径（建议用 buildObject 生成）
     * @param string $content     文件二进制内容
     * @param string $contentType MIME，默认 image/jpeg
     * @return string 上传成功的相对路径
     * @throws \RuntimeException
     */
    public function putObject(string $object, string $content, string $contentType = 'image/jpeg'): string
    {
        $object = ltrim($object, '/');
        if ($object === '') {
            throw new \RuntimeException('OSS 上传路径为空');
        }
        if ($content === '') {
            throw new \RuntimeException('OSS 上传内容为空');
        }

        // 优先 STS 临时凭证（与前端直传同角色权限）；PUT 因权限被拒时回退主账号 AK/SK
        $credentialsList = [];
        $sts = $this->stsCredentialsOrNull();
        if ($sts !== null) {
            $credentialsList[] = $sts;
        }
        if ($this->config['ak'] !== '' && $this->config['sk'] !== '') {
            $credentialsList[] = [
                'AccessKeyId'     => $this->config['ak'],
                'AccessKeySecret' => $this->config['sk'],
                'SecurityToken'   => '',
            ];
        }
        if (empty($credentialsList)) {
            throw new \RuntimeException('OSS 凭证缺失（STS 获取失败且未配置 aliyun_accessKeyId/Secret）');
        }

        $lastError = null;
        foreach ($credentialsList as $credentials) {
            try {
                $this->doPut($object, $content, $contentType, $credentials);
                return $object;
            } catch (\Throwable $e) {
                $lastError = $e;
                Log::warning('[oss] 上传失败（凭证=' . (($credentials['SecurityToken'] ?? '') !== '' ? 'sts' : 'ak') . '）：' . $e->getMessage());
            }
        }
        throw new \RuntimeException('OSS 上传失败：' . ($lastError ? $lastError->getMessage() : '未知错误'));
    }

    /**
     * objectKey → 对外访问 URL（CDN 优先，未配置 CDN 时回退 OSS 源站）
     */
    public function publicUrl(string $object): string
    {
        return ossFullUrl(ltrim($object, '/'));
    }

    /**
     * objectKey → **私有读**对象的短期签名 GET URL（OSS V1 签名）
     *
     * 用途：已签协议 PDF 等含个人敏感信息的文件。这类对象所在前缀必须**私有读**，
     * 且**不得**接入公开 CDN（或 CDN 必须配置回源鉴权），否则可绕过签名直连。
     *
     * 签名规范（OSS V1）：
     *   StringToSign = "GET\n\n\n{expires}\n" + CanonicalizedOSSHeaders + CanonicalizedResource
     *   Authorization 以 query 参数形式携带（OSSAccessKeyId / Expires / Signature）。
     *
     * @param string $object   bucket 内相对路径（objectKey，非 URL）
     * @param int    $ttl      有效期（秒），默认 300
     * @return string          带签名的完整访问 URL
     * @throws \RuntimeException 凭证缺失或路径为空
     */
    public function signedGetUrl(string $object, int $ttl = 300): string
    {
        $object = ltrim(trim($object), '/');
        if ($object === '') {
            throw new \RuntimeException('OSS 签名路径为空');
        }
        $ttl = max(10, min($ttl, 3600));
        $expires = time() + $ttl;

        // ⚠️ **优先主账号 AK/SK，STS 仅作兜底**（与 putObject 的取向相反，这是有意的）
        //
        // 实测证据（同一 objectKey、同一时刻、同一 sysConfig）：
        //   · 用 **STS 临时凭证**签发的下载 URL → `403 SignatureDoesNotMatch`
        //   · 用 **主账号 AK/SK** 签发的下载 URL → `206 Partial Content`（成功）
        // 原因在于「URL 签名 + STS」时 `x-oss-security-token` 的参与方式：
        // 本方法把它写进 CanonicalizedOSSHeaders，而该 token 实际是以 **query 参数**
        // (`security-token`) 下发的、请求头里并不存在 → 与 OSS 侧重算的签名不一致。
        //
        // 而「服务端生成下载签名 URL」是纯服务端操作，不需要 STS 的短时/最小权限特性，
        // 用长期主 AK 既正确又可靠（`putObject` 是「STS→AK 依次尝试」，故上传不受影响）。
        // 未配置主 AK 的部署（仅依赖 STS）才回退临时凭证 —— 该路径的签名问题需另行修复。
        $credentials = null;
        if ($this->config['ak'] !== '' && $this->config['sk'] !== '') {
            $credentials = [
                'AccessKeyId'     => $this->config['ak'],
                'AccessKeySecret' => $this->config['sk'],
                'SecurityToken'   => '',
            ];
        } else {
            $credentials = $this->stsCredentialsOrNull();
            if (empty($credentials['AccessKeyId'])) {
                throw new \RuntimeException('OSS 凭证缺失（未配置主账号 AK/SK，且 STS 获取失败）');
            }
            Log::warning('[oss] 未配置主账号 AK，下载签名回退 STS —— '
                . '该路径的 URL 签名可能因 security-token 处理不一致而报 SignatureDoesNotMatch');
        }

        $token = (string)($credentials['SecurityToken'] ?? '');
        // CanonicalizedOSSHeaders 需按字典序、小写头名、以 \n 结尾
        $canonicalHeaders = $token !== '' ? ('x-oss-security-token:' . $token . "\n") : '';
        $canonicalResource = '/' . $this->config['bucket'] . '/' . $object;

        $stringToSign = "GET\n\n\n" . $expires . "\n" . $canonicalHeaders . $canonicalResource;
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, (string)$credentials['AccessKeySecret'], true));

        $query = [
            'OSSAccessKeyId' => $credentials['AccessKeyId'],
            'Expires'        => $expires,
            'Signature'      => $signature,
        ];
        if ($token !== '') {
            // 使用 STS 凭证时，签名 URL 必须携带 security-token
            $query['security-token'] = $token;
        }

        $encodedObject = str_replace('%2F', '/', rawurlencode($object));
        return 'https://' . $this->originHost() . '/' . $encodedObject . '?' . http_build_query($query);
    }

    /**
     * 是否为受保护的私有读 objectKey（已签协议等）
     *
     * 用于在接口层做二次防护：命中该前缀的对象**禁止**走 publicUrl() / ossFullUrl()。
     */
    public static function isPrivateObject(string $object): bool
    {
        $object = ltrim(trim($object), '/');
        if ($object === '') {
            return false;
        }
        $prefix = trim((string)(sysConfig('oss')['aliyun_bucket_path'] ?? ''), '/');
        if ($prefix !== '' && strncmp($object, $prefix . '/', strlen($prefix) + 1) === 0) {
            $object = substr($object, strlen($prefix) + 1);
        }
        return strncmp($object, 'esign/', 6) === 0;
    }

    // ===================== 私有 =====================

    private function doPut(string $object, string $content, string $contentType, array $credentials): void
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $token = (string)($credentials['SecurityToken'] ?? '');

        // 签名规范（OSS V1）：
        // StringToSign = VERB \n Content-MD5 \n Content-Type \n Date \n CanonicalizedOSSHeaders + CanonicalizedResource
        $canonicalHeaders = $token !== '' ? ('x-oss-security-token:' . $token . "\n") : '';
        $canonicalResource = '/' . $this->config['bucket'] . '/' . $object;
        $stringToSign = "PUT\n\n" . $contentType . "\n" . $date . "\n" . $canonicalHeaders . $canonicalResource;
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, (string)$credentials['AccessKeySecret'], true));

        $headers = [
            'Date: ' . $date,
            'Content-Type: ' . $contentType,
            'Authorization: OSS ' . $credentials['AccessKeyId'] . ':' . $signature,
        ];
        if ($token !== '') {
            $headers[] = 'x-oss-security-token: ' . $token;
        }

        // objectKey 需 URL 编码（保留路径分隔符 /）
        $encodedObject = str_replace('%2F', '/', rawurlencode($object));
        $ch = curl_init('https://' . $this->originHost() . '/' . $encodedObject);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => 'PUT',
            CURLOPT_POSTFIELDS     => $content,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false) {
            throw new \RuntimeException('OSS 请求失败：' . $err . '(#' . $errno . ')');
        }
        if ($status !== 200) {
            throw new \RuntimeException('HTTP ' . $status . ' ' . mb_substr((string)$resp, 0, 200));
        }
    }

    /**
     * OSS 源站 host（去 scheme）
     */
    private function originHost(): string
    {
        $host = ossOriginHost();
        $host = (string)preg_replace('#^https?:#i', '', $host);
        $host = ltrim($host, '/');
        if ($host === '') {
            // ossOriginHost 在 bucket 缺失时返回空串，此处兜底按配置拼装
            $region = $this->config['region'];
            if ($region !== '' && strpos($region, 'oss-') !== 0) {
                $region = 'oss-' . $region;
            }
            $host = $this->config['bucket'] . '.' . $region . '.aliyuncs.com';
        }
        return $host;
    }

    /**
     * 获取 STS 临时凭证（Redis 缓存至过期前 60s），失败返回 null（由调用方回退主 AK）
     */
    private function stsCredentialsOrNull(): ?array
    {
        $cached = Redis::get(self::STS_CACHE_KEY);
        if (!empty($cached)) {
            $arr = @unserialize((string)$cached);
            if (is_array($arr) && !empty($arr['AccessKeyId']) && !empty($arr['AccessKeySecret'])) {
                // 缓存键虽设了 TTL，仍显式校验过期：Redis 失效/时钟回拨时，
                // 返回**已过期**的临时凭证会让调用方收到 403 而非「获取失败」
                $expireAt = isset($arr['Expiration']) ? strtotime((string)$arr['Expiration']) : false;
                if ($expireAt === false || $expireAt > time() + 60) {
                    return $arr;
                }
                Log::warning('[oss] STS 缓存凭证已过期，将重新获取');
            }
        }
        try {
            $credentials = (new AliyunStsService())->makeStsCredentials();
        } catch (\Throwable $e) {
            Log::warning('[oss] STS 凭证获取异常：' . $e->getMessage());
            return null;
        }
        if (empty($credentials) || empty($credentials['AccessKeyId'])) {
            return null;
        }
        $expireAt = isset($credentials['Expiration']) ? strtotime((string)$credentials['Expiration']) : false;
        $ttl = $expireAt ? max(60, $expireAt - time() - 60) : 600;
        Redis::set(self::STS_CACHE_KEY, serialize($credentials), 'ex', $ttl);
        return $credentials;
    }
}
