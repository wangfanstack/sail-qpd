<?php

namespace app\api\service;

use app\api\model\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use support\Log;

/**
 * IM（HiChat）无感登录服务
 *
 * 负责：
 *  1. 取当前登录用户信息
 *  2. 按 HMAC-SHA256 规则生成 Authorization 签名
 *  3. 调用 HiChat「商户同步用户」接口
 *  4. 将错误码统一封装为异常（带 code 与中文文案），成功时归一化返回 token
 */
class ImService
{
    /**
     * HiChat 需要统一处理的业务错误码 -> 中文文案
     */
    const ERROR_MESSAGES = [
        20004 => '用户不存在或已被禁用',
        20005 => '应用不存在或未授权',
        20006 => '签名验证失败',
        30000 => '请求参数缺失或格式错误',
        30001 => '请求过于频繁，请稍后再试',
        30003 => '服务暂时不可用，请稍后再试',
    ];

    /**
     * 瞬时错误码（可重试）
     */
    const RETRYABLE_CODES = [30001, 30003];

    /**
     * 资料同步接口：可重试错误码（内部/DB 异常或并发冲突，调用方应退避重试）
     * 10006 资料同步失败（瞬时）；10007 并发冲突需重试
     */
    const PROFILE_RETRYABLE_CODES = [10006, 10007];

    /**
     * 资料同步接口：不可重试错误码 -> 中文文案
     * 10001 参数无效；40001 用户已被禁用；2000x 鉴权类失败；3000x 商户类错误
     * 注：upsert 语义下已无「用户不存在」(40000)，接口会在用户缺失时自动创建
     */
    const PROFILE_FATAL_MESSAGES = [
        10001 => '参数无效',
        40001 => 'IM 用户已被禁用',
        20004 => 'HMAC 签名验证失败',
        20005 => 'Nonce 防重放失败',
        20006 => '请求时间戳过期',
        30000 => '商户不存在',
        30001 => '商户已被禁用',
        30003 => '商户未开通 IM 服务',
    ];

    /**
     * 复用的 Guzzle 客户端（按 base_url 缓存）
     * @var Client[]
     */
    private static array $clients = [];

    /**
     * 无感登录（商户同步用户）
     *
     * @param int $userId 当前登录用户 ID（由 ApiTokenCheck 中间件注入）
     * @return array {access_token, refresh_token, expires_in, token_type}
     * @throws \Exception 统一封装的 IM 错误（code 为 HiChat 错误码）
     */
    public function silentLogin(int $userId): array
    {
        if ($userId <= 0) {
            throw new \Exception('未获取到登录用户信息', -1);
        }

        $user = $this->getUserInfo($userId);

        // IM 启用状态校验：仅在开启(im_status=1)时才允许执行无感登录，关闭态(0)直接中止
        if ((int)($user['im_status'] ?? 0) !== 1) {
            throw new \Exception('用户未开启 IM 登录', -1);
        }

        $config = config('im.hichat', []);
        $appId = $config['app_id'] ?? '';
        $appSecret = $config['app_secret'] ?? '';
        $baseUrl = rtrim($config['base_url'] ?? '', '/');
        $path = $config['sync_user_path'] ?? '/api/merchant/sync-user';

        if ($appId === '' || $appSecret === '' || $baseUrl === '') {
            Log::error('IM配置缺失', ['user_id' => $userId]);
            throw new \Exception('IM 服务未配置，请联系管理员', -1);
        }

        $verifySsl  = (bool)($config['verify_ssl'] ?? false);
        $timeout    = (int)($config['timeout'] ?? 10);
        $retryCount = (int)($config['retry_count'] ?? 1);
        $retryDelay = (int)($config['retry_delay_us'] ?? 500000);

        // 请求体：app_id + 当前用户信息，platform 默认 web
        $payload = [
            'app_id'     => $appId,
            'user_id'    => (string)$user['id'],
            'account'    => $user['username'],
            'nickname'   => $user['nickname'],
            'avatar_url' => $user['avatar_url'],
            'phone'      => $user['phone'],
            'email'      => $user['email'],
            'platform'   => 'web',
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signAlgo = $config['sign_algo'] ?? 'sha256';

        Log::info('IM无感登录请求', ['user_id' => $userId, 'url' => $baseUrl . $path]);

        $client = $this->getClient($baseUrl, $timeout, $verifySsl);
        $maxAttempts = 1 + max(0, $retryCount);
        $lastException = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                // 每次尝试重新生成 nonce/timestamp/签名，避免重试时复用同一签名被防重放机制判为重放
                $authHeaders = $this->buildAuthHeaders($appId, $appSecret, $signAlgo);

                $response = $client->post($path, [
                    'headers' => array_merge($authHeaders, [
                        'Content-Type' => 'application/json',
                        'Accept'       => 'application/json',
                    ]),
                    'body' => $bodyJson,
                ]);

                $httpStatus = $response->getStatusCode();
                $contents = $response->getBody()->getContents();
                setErrLog($contents);
                $result = json_decode($contents, true);

                if (!is_array($result)) {
                    Log::error('IM无感登录返回非 JSON', [
                        'user_id'     => $userId,
                        'http_status' => $httpStatus,
                        'response'    => mb_substr((string)$contents, 0, 500),
                    ]);
                    throw new \Exception('IM 服务返回异常', 30003);
                }

                // 非 2xx 状态码记录日志，便于排查
                if ($httpStatus < 200 || $httpStatus >= 300) {
                    Log::warning('IM无感登录 HTTP 非 2xx', [
                        'user_id'     => $userId,
                        'http_status' => $httpStatus,
                        'biz_code'    => $result['code'] ?? null,
                    ]);
                }

                return $this->parseResult($result);
            } catch (\Exception $e) {
                $code = (int)$e->getCode();
                $isRetryable = in_array($code, self::RETRYABLE_CODES, true)
                    || $e instanceof GuzzleException;

                if ($isRetryable && $attempt < $maxAttempts) {
                    Log::warning('IM无感登录瞬时错误，准备重试', [
                        'user_id' => $userId,
                        'code'    => $code,
                        'attempt' => $attempt,
                        'error'   => $e->getMessage(),
                    ]);
                    if ($retryDelay > 0) {
                        usleep($retryDelay);
                    }
                    $lastException = $e;
                    continue;
                }

                // 非瞬时错误或重试次数已用完，直接抛出
                throw $e;
            }
        }

        throw $lastException ?? new \Exception('IM 服务调用失败', 30003);
    }

    /**
     * 商户用户资料变更实时同步（增量字段）
     *
     * 调用 HiChat POST /api/merchant/sync-user-profile，仅提交发生变更的字段。
     * 该接口为 upsert 语义：用户不存在时自动创建（返回 is_new=true），存在时仅更新。
     * 错误分类策略（供队列消费者使用）：
     *  - 可重试错误（10006 / 10007 / 网络异常 / 非 JSON / 未知 5xx）：抛出异常，由 redis-queue 按退避策略自动重试
     *  - 不可重试错误（10001/40001/20004/20005/20006/30000/30001/30003）：记录日志后直接返回，避免无效重试
     *  - 成功（含幂等跳过 applied=false 及首次创建 is_new=true）：记录 info 日志后返回
     *
     * @param array $profile ['user_id' => string, 'nickname' => ?string, 'avatar_url' => ?string, 'phone' => ?string, 'version' => int]
     * @throws \Exception 仅在可重试错误时抛出
     */
    public function syncUserProfile(array $profile): void
    {
        $userId = (string)($profile['user_id'] ?? '');
        if ($userId === '') {
            Log::warning('IM资料同步缺少 user_id，放弃', ['profile' => $profile]);
            return;
        }

        // 组装增量 payload：仅携带实际变更的字段
        $payload = ['user_id' => $userId];
        if (isset($profile['nickname']) && $profile['nickname'] !== '') {
            $payload['nickname'] = (string)$profile['nickname'];
        }
        if (isset($profile['avatar_url']) && $profile['avatar_url'] !== '') {
            $payload['avatar_url'] = (string)$profile['avatar_url'];
        }
        if (isset($profile['phone']) && $profile['phone'] !== '') {
            $payload['phone'] = (string)$profile['phone'];
        }
        if (isset($profile['email']) && $profile['email'] !== '') {
            $payload['email'] = (string)$profile['email'];
        }
        if (count($payload) === 1) {
            Log::warning('IM资料同步无有效变更字段，放弃', ['user_id' => $userId]);
            return;
        }
        // 单调递增版本号，用于接口幂等与防乱序覆盖
        $version = (int)($profile['version'] ?? 0);
        if ($version > 0) {
            $payload['version'] = $version;
        }

        $config = config('im.hichat', []);
        $appId = $config['app_id'] ?? '';
        $appSecret = $config['app_secret'] ?? '';
        $baseUrl = rtrim($config['base_url'] ?? '', '/');
        $path = $config['sync_user_profile_path'] ?? '/api/merchant/sync-user-profile';

        if ($appId === '' || $appSecret === '' || $baseUrl === '') {
            Log::error('IM配置缺失，资料同步放弃', ['user_id' => $userId]);
            return;
        }

        $verifySsl = (bool)($config['verify_ssl'] ?? false);
        $timeout   = (int)($config['timeout'] ?? 10);
        $signAlgo  = $config['sign_algo'] ?? 'sha256';

        $bodyJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $client = $this->getClient($baseUrl, $timeout, $verifySsl);

        try {
            // 每次调用重新生成 nonce/timestamp/签名，避免防重放机制判为重放
            $authHeaders = $this->buildAuthHeaders($appId, $appSecret, $signAlgo);

            $response = $client->post($path, [
                'headers' => array_merge($authHeaders, [
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ]),
                'body' => $bodyJson,
            ]);

            $httpStatus = $response->getStatusCode();
            $contents = $response->getBody()->getContents();
            $result = json_decode($contents, true);

            if (!is_array($result)) {
                Log::error('IM资料同步返回非 JSON', [
                    'user_id'     => $userId,
                    'http_status' => $httpStatus,
                    'response'    => mb_substr((string)$contents, 0, 500),
                ]);
                // 响应异常视为瞬时故障，交由队列重试
                throw new \Exception('IM 资料同步返回异常', 10006);
            }

            $code = (int)($result['code'] ?? -1);

            if ($code === 0) {
                $data = is_array($result['data'] ?? null) ? $result['data'] : [];
                Log::info('IM资料同步成功', [
                    'user_id'         => $userId,
                    'is_new'          => $data['is_new'] ?? null,
                    'applied'         => $data['applied'] ?? null,
                    'profile_version' => $data['profile_version'] ?? null,
                    'version'         => $version,
                ]);
                return;
            }

            // 不可重试错误：记录后放弃，避免队列无效重试
            if (array_key_exists($code, self::PROFILE_FATAL_MESSAGES)) {
                Log::warning('IM资料同步不可重试错误，放弃', [
                    'user_id' => $userId,
                    'code'    => $code,
                    'message' => $result['message'] ?? self::PROFILE_FATAL_MESSAGES[$code],
                ]);
                return;
            }

            // 可重试错误（10006）及未知错误码：抛出交由队列退避重试
            Log::warning('IM资料同步可重试错误', [
                'user_id'     => $userId,
                'code'        => $code,
                'http_status' => $httpStatus,
                'message'     => $result['message'] ?? '',
            ]);
            throw new \Exception($result['message'] ?? 'IM 资料同步失败', $code ?: 10006);
        } catch (GuzzleException $e) {
            // 网络类异常：可重试
            Log::warning('IM资料同步网络异常', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);
            throw new \Exception('IM 资料同步网络异常: ' . $e->getMessage(), 10006);
        }
    }

    /**
     * 解析 HiChat 返回结果
     *
     * @param array $result HiChat 响应体
     * @return array {access_token, refresh_token, expires_in, token_type}
     * @throws \Exception
     */
    protected function parseResult(array $result): array
    {
        $code = (int)($result['code'] ?? 0);

        // 命中已知业务错误码 -> 统一抛出（瞬时错误码由上层 for 循环决定是否重试）
        if (array_key_exists($code, self::ERROR_MESSAGES)) {
            // 优先使用 HiChat 返回的原始消息，回退到本地映射
            $msg = $result['message'] ?? $result['msg'] ?? self::ERROR_MESSAGES[$code];
            throw new \Exception($msg, $code);
        }

        // 兼容 token 位于 data 下或顶层（以及 access_token / token 两种常见字段名）
        $data = $result['data'] ?? $result;
        $tokenCandidates = [
            $data['access_token'] ?? null,
            $result['access_token'] ?? null,
            $data['token'] ?? null,
            $result['token'] ?? null,
        ];

        $accessToken = '';
        foreach ($tokenCandidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                $accessToken = $candidate;
                break;
            }
        }

        // 成功响应但未匹配到约定的 token 字段：
        // 不再当作 -1 失败抛错（那会让前端收到 code=-1、data=null），
        // 而是原样透传业务数据，保证成功响应 code=0 且 data 非空；
        // 同时记录响应结构，便于后续按 HiChat 实际字段精确映射。
        if ($accessToken === '') {
            Log::warning('IM无感登录成功响应未匹配到 token 字段，原样透传业务数据', [
                'biz_code'  => $code,
                'top_keys'  => array_keys($result),
                'data_keys' => is_array($data) ? array_keys($data) : gettype($data),
            ]);
            return $data;
        }

        return [
            'access_token'  => $accessToken,
            'refresh_token' => $data['refresh_token'] ?? $result['refresh_token'] ?? '',
            'expires_in'    => (int)($data['expires_in'] ?? $result['expires_in'] ?? 0),
            'token_type'    => $data['token_type'] ?? $result['token_type'] ?? 'Bearer',
        ];
    }

    /**
     * 生成 HMAC-SHA256 签名所需的请求头（X-App-ID / X-Timestamp / X-Nonce / X-Signature）
     *
     * 签名规则（以 HiChat 官方为准）：
     *   1. 参与签名的固定参数：app_id、nonce、timestamp（不含 body / method / path）
     *   2. 按参数 key 字典序升序排序：app_id < nonce < timestamp
     *   3. 拼接待签名串：app_id=<AppID>&nonce=<Nonce>&timestamp=<Timestamp>
     *   4. signature = HMAC_SHA256(signStr, app_secret)
     *   5. 输出编码：小写十六进制（hash_hmac 默认即为小写 hex）
     *
     * HiChat 通过独立请求头接收这 3 个参数与签名值（见 CORS 头 X-App-ID/X-Timestamp/X-Nonce/X-Signature）。
     *
     * @return array {X-App-ID, X-Timestamp, X-Nonce, X-Signature}
     */
    protected function buildAuthHeaders(string $appId, string $appSecret, string $algo): array
    {
        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));

        // 固定 3 个参数，按 key 字典序升序：app_id < nonce < timestamp
        $signParams = [
            'app_id'   => $appId,
            'nonce'    => $nonce,
            'timestamp' => (string)$timestamp,
        ];
        ksort($signParams);

        // 拼接为 k=v&k=v&k=v 形式（ksort 后顺序即 app_id < nonce < timestamp）
        $signStr = 'app_id=' . $signParams['app_id']
            . '&nonce=' . $signParams['nonce']
            . '&timestamp=' . $signParams['timestamp'];

        // HMAC-SHA256，小写十六进制输出
        $signature = hash_hmac($algo, $signStr, $appSecret);

        return [
            'X-App-ID'    => $appId,
            'X-Timestamp' => (string)$timestamp,
            'X-Nonce'     => $nonce,
            'X-Signature' => $signature,
        ];
    }

    /**
     * 取（或复用）Guzzle 客户端
     */
    protected function getClient(string $baseUrl, int $timeout, bool $verifySsl): Client
    {
        $key = $baseUrl . '|' . ($verifySsl ? '1' : '0');
        if (!isset(self::$clients[$key])) {
            self::$clients[$key] = new Client([
                'base_uri'    => $baseUrl,
                'timeout'     => $timeout,
                'verify'      => $verifySsl,
                // 不对 4xx/5xx 抛异常，让我们能读取响应体解析 HiChat 的真实错误码
                'http_errors' => false,
            ]);
        }
        return self::$clients[$key];
    }

    /**
     * 取当前登录用户的同步信息
     *
     * @return array {id, nickname, avatar_url, phone}
     * @throws \Exception
     */
    protected function getUserInfo(int $userId): array
    {
        $user = (new Users())->find($userId);
        if (empty($user)) {
            throw new \Exception('用户不存在', -1);
        }

        $avatarUrl = '';
        try {
            // getFilesAttr 是全局函数（app/functions.php），不是模型方法
            $fileInfo = getFilesAttr($user['head_img'] ?? '');
            $avatarUrl = $fileInfo['url'] ?? '';
        } catch (\Throwable $e) {
            $avatarUrl = $user['head_img'] ?? '';
        }

        return [
            'id'         => $user['id'],
            'username'   => $user['username'] ?? '',
            'nickname'   => $user['nick_name'] ?? ($user['username'] ?? ''),
            'avatar_url' => $avatarUrl,
            'phone'      => $user['mobile'] ?? '',
            'email'      => $user['email'] ?? '',
            'im_status'  => $user['im_status'] ?? 0,
        ];
    }
}
