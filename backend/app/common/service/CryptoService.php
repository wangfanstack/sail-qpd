<?php

namespace app\common\service;

/**
 * 敏感字段加解密与脱敏（身份证号等）—— 唯一出入口
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §14.2 / §14.3
 *
 * 硬约束：
 *  1. AES-256-GCM，密文格式 `v1:{base64(iv ‖ ciphertext ‖ tag)}`；
 *  2. 密钥仅来自 `.env` 的 `CRYPTO_KEY`（32 字节），**缺失时抛异常**，
 *     由调用方明确报错，**禁止降级为明文存储**；
 *  3. 任何日志、异常信息、调试输出**不得包含明文**（本类所有异常信息均不含明文）。
 *
 * 密文布局：iv(12 字节) + ciphertext(N) + tag(16 字节)，整体 base64 后加 `v1:` 前缀。
 */
class CryptoService
{
    /** 密文版本前缀 */
    private const PREFIX = 'v1:';

    /** GCM 推荐 IV 长度（字节） */
    private const IV_LEN = 12;

    /** GCM 认证标签长度（字节） */
    private const TAG_LEN = 16;

    /**
     * 加密敏感字符串
     *
     * @param string $plain 明文（如 18 位身份证号）
     * @return string 形如 `v1:xxxxx` 的密文
     * @throws \RuntimeException 密钥缺失 / 加密失败（**信息中不含明文**）
     */
    public static function encrypt(string $plain): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            throw new \RuntimeException('加密内容为空');
        }

        $key = self::key();
        $iv  = random_bytes(self::IV_LEN);
        $tag = '';

        $cipherRaw = openssl_encrypt(
            $plain,
            (string)config('crypto.cipher', 'aes-256-gcm'),
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LEN
        );

        if ($cipherRaw === false || $tag === '') {
            throw new \RuntimeException('敏感信息加密失败');
        }

        return self::PREFIX . base64_encode($iv . $cipherRaw . $tag);
    }

    /**
     * 解密
     *
     * @param string $payload 密文（`v1:xxxxx`）
     * @return string 明文；空串表示入参为空
     * @throws \RuntimeException 格式非法 / 密钥缺失 / 密文被篡改
     */
    public static function decrypt(string $payload): string
    {
        $payload = trim($payload);
        if ($payload === '') {
            return '';
        }
        if (!self::isEncrypted($payload)) {
            throw new \RuntimeException('密文格式非法（缺少版本前缀）');
        }

        $raw = base64_decode(substr($payload, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= self::IV_LEN + self::TAG_LEN) {
            throw new \RuntimeException('密文内容非法');
        }

        $iv        = substr($raw, 0, self::IV_LEN);
        $tag       = substr($raw, -self::TAG_LEN);
        $cipherRaw = substr($raw, self::IV_LEN, -self::TAG_LEN);

        $plain = openssl_decrypt(
            $cipherRaw,
            (string)config('crypto.cipher', 'aes-256-gcm'),
            self::key(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plain === false) {
            throw new \RuntimeException('敏感信息解密失败（密钥不匹配或密文被篡改）');
        }
        return $plain;
    }

    /**
     * 判断给定值是否为本服务产出的密文
     */
    public static function isEncrypted(string $value): bool
    {
        return strncmp(trim($value), self::PREFIX, strlen(self::PREFIX)) === 0;
    }

    /**
     * 身份证号脱敏：保留前 3 位 + 后 4 位
     *
     * 输入兼容明文与密文：密文会先解密再脱敏；解密失败时**返回空串**（不抛错、不外泄）。
     * 任何接口响应 / 后台列表 / 导出**一律使用本方法**，禁止下发明文。
     *
     * @param string $value 明文或密文
     * @return string 形如 `310***********1234`；输入为空或不可解析时返回空串
     */
    public static function maskIdCard(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        try {
            $plain = self::isEncrypted($value) ? self::decrypt($value) : $value;
        } catch (\Throwable $e) {
            return '';
        }
        return self::maskPlain($plain);
    }

    /**
     * 明文脱敏（内部使用，输入必须是明文）
     */
    public static function maskPlain(string $plain): string
    {
        $plain = trim($plain);
        $len = strlen($plain);
        if ($len === 0) {
            return '';
        }
        if ($len <= 7) {
            // 过短时全部打码，避免泄露
            return str_repeat('*', $len);
        }
        return substr($plain, 0, 3) . str_repeat('*', $len - 7) . substr($plain, -4);
    }

    /**
     * 读取并归一化密钥（32 字节）
     *
     * 支持三种书写形式：32 字节原始字符串 / 64 位十六进制 / base64(32 字节)。
     *
     * @throws \RuntimeException 密钥缺失或长度非法
     */
    private static function key(): string
    {
        $raw = (string)config('crypto.key', '');
        if ($raw === '') {
            throw new \RuntimeException('加密密钥未配置（CRYPTO_KEY），拒绝以明文方式存储敏感信息');
        }

        // ① 原始 32 字节
        if (strlen($raw) === 32) {
            return $raw;
        }
        // ② 64 位十六进制
        if (strlen($raw) === 64 && ctype_xdigit($raw)) {
            return hex2bin($raw);
        }
        // ③ base64(32 字节)
        $decoded = base64_decode($raw, true);
        if ($decoded !== false && strlen($decoded) === 32) {
            return $decoded;
        }

        throw new \RuntimeException('加密密钥长度非法（CRYPTO_KEY 需为 32 字节、64 位十六进制或 base64 编码）');
    }
}
