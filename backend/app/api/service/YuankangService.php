<?php

namespace app\api\service;

use app\api\model\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use support\Log;

/**
 * 圆康 AI 合作伙伴登录服务
 *
 * 对接文档：《圆康商城接入圆康 AI》
 * 职责：
 *  1. 读取并校验 config/yuankang.php 配置（密钥缺失时给出明确中文提示，不透出 500）
 *  2. 组装 externalUserId（= 商城用户主键 id）与 displayName（昵称，超长截断）
 *  3. 以 HTTP Basic(client_id:client_secret) 调用圆康「换取一次性登录码」接口
 *  4. 拼装圆康授权页（embed）链接，连同当前用户基础信息返回给前端
 *  5. 映射上游 400 / 401 / 403 与网络异常为可读中文文案
 *
 * 安全约定：
 *  - client_secret 仅用于服务端 Basic 请求头，绝不下发前端、绝不写入日志；
 *  - 不使用「商城用户 ID 直接拼 URL」代替 login_code（文档明确禁止）；
 *  - login_code 一次性且约 90 秒过期，本服务不做任何缓存。
 */
class YuankangService
{
    /**
     * 圆康返回的非 2xx HTTP 状态码 -> 中文提示（依据对接文档「常见错误」表）
     */
    const HTTP_ERROR_MESSAGES = [
        400 => '圆康用户标识格式不正确',
        401 => '圆康对接密钥错误，请联系管理员核对配置',
        403 => '圆康应用已停用，请联系圆康开通',
    ];

    /**
     * 复用的 Guzzle 客户端（按 base_url + verify 缓存，避免重复握手）
     * @var Client[]
     */
    private static array $clients = [];

    /**
     * 获取圆康 AI 入口（服务端换一次性登录码 + 拼授权页链接）
     *
     * @param int $userId 当前登录用户 ID（由 ApiTokenCheck 中间件注入）
     * @return array {
     *     embed_url: string,   圆康授权页完整链接，前端用 WebView/系统浏览器打开
     *     login_code: string,  一次性登录码（已包含在 embed_url 中）
     *     expires_in: int,     登录码有效期（秒），约 90
     *     user: array         当前商城用户基础信息 {id, username, nick_name, head_img}
     * }
     * @throws \Exception 配置缺失 / 用户不存在 / 上游错误 / 网络异常（code 统一为 -1）
     */
    public function entry(int $userId): array
    {
        if ($userId <= 0) {
            throw new \Exception('未获取到登录用户信息', -1);
        }

        // ---------- 1. 读取并校验配置 ----------
        $config = config('yuankang', []);
        $clientId     = trim((string)($config['client_id'] ?? ''));
        $clientSecret = (string)($config['client_secret'] ?? '');
        $baseUrl      = rtrim((string)($config['base_url'] ?? ''), '/');
        $loginPath    = (string)($config['partner_login_path'] ?? '/api/v1/oauth/partner-logins');
        $embedPath    = (string)($config['embed_path'] ?? '/embed');

        if ($clientId === '' || $clientSecret === '' || $baseUrl === '') {
            Log::error('圆康配置缺失', ['user_id' => $userId]);
            throw new \Exception('圆康对接未配置，请联系管理员', -1);
        }

        $verifySsl = (bool)($config['verify_ssl'] ?? true);
        $timeout   = (int)($config['timeout'] ?? 10);

        // ---------- 2. 取用户并组装 externalUserId ----------
        $user = (new Users())->find($userId);
        if (empty($user)) {
            throw new \Exception('用户不存在', -1);
        }

        // externalUserId 固定取商城用户主键，稳定不变（已与业务确认）
        $externalUserId = (string)$user['id'];
        $idPattern = $config['external_user_id_pattern'] ?? '/^[A-Za-z0-9_.:@+=\/-]{1,128}$/';
        if (!preg_match($idPattern, $externalUserId)) {
            // 理论上不会命中（主键恒为数字），作为兜底防御，避免请求发出后才被圆康以 400 拒绝
            Log::error('圆康 externalUserId 格式不合法', ['user_id' => $userId, 'external_user_id' => $externalUserId]);
            throw new \Exception('圆康用户标识格式不正确', -1);
        }

        $payload = ['externalUserId' => $externalUserId];
        $displayName = $this->buildDisplayName($user, (int)($config['display_name_max_length'] ?? 80));
        if ($displayName !== '') {
            // displayName 可选：仅在能取到称呼时才提交，避免提交空串
            $payload['displayName'] = $displayName;
        }

        // ---------- 3. 调用圆康换取一次性登录码 ----------
        $client = $this->getClient($baseUrl, $timeout, $verifySsl);
        $bodyJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        Log::info('圆康换取登录码请求', ['user_id' => $userId, 'url' => $baseUrl . $loginPath]);

        try {
            $response = $client->post($loginPath, [
                'headers' => [
                    // 仅服务端可见的 Basic 鉴权；切勿把该头或密钥回传前端
                    'Authorization' => 'Basic ' . base64_encode($clientId . ':' . $clientSecret),
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ],
                'body' => $bodyJson,
            ]);
        } catch (GuzzleException $e) {
            // 网络不可达 / 超时 / DNS 失败等：不向用户暴露内部细节
            Log::warning('圆康换取登录码网络异常', ['user_id' => $userId, 'error' => $e->getMessage()]);
            throw new \Exception('圆康服务暂时不可用，请稍后再试', -1);
        }

        // ---------- 4. 解析响应 ----------
        $httpStatus = $response->getStatusCode();
        $contents   = (string)$response->getBody()->getContents();
        $result     = json_decode($contents, true);

        if ($httpStatus < 200 || $httpStatus >= 300) {
            Log::warning('圆康换取登录码失败', [
                'user_id'     => $userId,
                'http_status' => $httpStatus,
                'response'    => mb_substr($contents, 0, 500),
            ]);
            throw new \Exception(self::HTTP_ERROR_MESSAGES[$httpStatus] ?? '圆康服务返回异常，请稍后再试', -1);
        }

        if (!is_array($result)) {
            Log::error('圆康换取登录码返回非 JSON', [
                'user_id'     => $userId,
                'http_status' => $httpStatus,
                'response'    => mb_substr($contents, 0, 500),
            ]);
            throw new \Exception('圆康服务返回异常，请稍后再试', -1);
        }

        // 文档成功返回：{"code":"……","expiresIn":90}；兼容 code/login_code 两种字段名
        $loginCode = '';
        foreach (['code', 'login_code', 'loginCode'] as $field) {
            if (isset($result[$field]) && is_string($result[$field]) && $result[$field] !== '') {
                $loginCode = $result[$field];
                break;
            }
        }
        if ($loginCode === '') {
            Log::error('圆康换取登录码响应缺少 code 字段', [
                'user_id'  => $userId,
                'top_keys' => array_keys($result),
            ]);
            throw new \Exception('圆康服务返回异常，请稍后再试', -1);
        }

        $expiresIn = (int)($result['expiresIn'] ?? $result['expires_in'] ?? 90);

        // 文档指定：https://ai.caishen88.ai/embed?client_id={client_id}&login_code={code}
        $embedUrl = $baseUrl . $embedPath . '?' . http_build_query([
            'client_id'  => $clientId,
            'login_code' => $loginCode,
        ], '', '&', PHP_QUERY_RFC3986);

        Log::info('圆康换取登录码成功', [
            'user_id'    => $userId,
            'expires_in' => $expiresIn,
        ]);

        // ---------- 5. 返回前端所需数据 ----------
        return [
            'embed_url'  => $embedUrl,
            'login_code' => $loginCode,
            'expires_in' => $expiresIn,
            'user'       => [
                'id'       => (int)$user['id'],
                'username' => (string)($user['username'] ?? ''),
                'nick_name' => (string)($user['nick_name'] ?? ''),
                'head_img' => $this->buildAvatarUrl($user['head_img'] ?? ''),
            ],
        ];
    }

    /**
     * 生成用于圆康授权窗展示的 displayName
     *
     * 取值优先级：昵称 nick_name > 真实姓名 true_name > 登录账号 username；
     * 超出圆康限制（80 字符）时按 mb_substr 截断，并清除换行等控制字符。
     *
     * @param mixed $user 用户模型数据（think\Model，支持数组方式访问）
     * @param int $maxLength 最大字符数
     * @return string 无可用称呼时返回空串（调用方将不提交该字段）
     */
    protected function buildDisplayName($user, int $maxLength = 80): string
    {
        foreach (['nick_name', 'true_name', 'username'] as $field) {
            $value = trim((string)($user[$field] ?? ''));
            if ($value !== '') {
                // 去掉换行/制表等控制字符，避免污染授权窗展示
                $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
                $value = trim($value);
                if ($value === '') {
                    continue;
                }
                return $maxLength > 0 ? mb_substr($value, 0, $maxLength) : $value;
            }
        }
        return '';
    }

    /**
     * 头像地址归一化（与 ImService 保持一致：getFilesAttr 解析为完整 URL，失败则回退原值）
     */
    protected function buildAvatarUrl($headImg): string
    {
        $headImg = (string)$headImg;
        if ($headImg === '') {
            return '';
        }
        try {
            // getFilesAttr 是全局函数（app/functions.php），不是模型方法
            $fileInfo = getFilesAttr($headImg);
            return (string)($fileInfo['url'] ?? $headImg);
        } catch (\Throwable $e) {
            return $headImg;
        }
    }

    /**
     * 取（或复用）Guzzle 客户端
     *
     * base_uri 交由 Guzzle 管理；http_errors=false 便于读取 4xx/5xx 响应体与状态码自行映射文案。
     */
    protected function getClient(string $baseUrl, int $timeout, bool $verifySsl): Client
    {
        $key = $baseUrl . '|' . ($verifySsl ? '1' : '0');
        if (!isset(self::$clients[$key])) {
            self::$clients[$key] = new Client([
                'base_uri'    => $baseUrl,
                'timeout'     => $timeout,
                'verify'      => $verifySsl,
                'http_errors' => false,
            ]);
        }
        return self::$clients[$key];
    }
}
