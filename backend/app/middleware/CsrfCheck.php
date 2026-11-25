<?php


namespace app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 管理后台 CSRF 防护中间件（风险 R3）
 *
 * 机制：
 *  - 每个会话在 session 中持有唯一令牌 admin_csrf_token（缺失时生成，不在每次响应轮换，避免并发 AJAX 竞态）。
 *  - 状态变更类方法（POST/PUT/DELETE/PATCH）必须携带请求头 X-CSRF-TOKEN 且与会话令牌一致，否则拒绝（403）。
 *  - 安全方法（GET/HEAD/OPTIONS）免校验。
 *  - 每个响应通过响应头 X-Csrf-Token 回传当前令牌，前端在 complete 回调中刷新 window.CONFIG.CSRF_TOKEN。
 *
 * 前端已内置支持：modules/common.js 的 common.headers() 发送 X-CSRF-TOKEN，complete 回调读取 X-Csrf-Token。
 *
 * Class CsrfCheck
 * @package app\middleware
 */
class CsrfCheck implements MiddlewareInterface
{
    /**
     * 会话中存储 CSRF 令牌的键名
     */
    protected const SESSION_KEY = 'admin_csrf_token';

    /**
     * 需要校验 CSRF 的请求方法
     */
    protected array $unsafeMethods = ['POST', 'PUT', 'DELETE', 'PATCH'];

    /**
     * 令牌长度（字节）
     */
    protected const TOKEN_LENGTH = 32;

    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        $token = $this->ensureToken($request);

        // 状态变更类方法校验令牌
        if ($this->needVerify($request)) {
            $failed = $this->verify($request, $token);
            if ($failed !== null) {
                return $failed;
            }
        }

        $response = $handler($request);

        // 每个响应回传当前令牌，供前端刷新（即便失败也已在失败响应中回传）
        if ($response instanceof Response) {
            $response->withHeader('X-Csrf-Token', $token);
        }
        return $response;
    }

    /**
     * 确保会话中存在 CSRF 令牌；不存在则生成（不覆盖已有令牌，避免并发竞态）
     */
    protected function ensureToken(\app\common\basic\Request|Request $request): string
    {
        $session = $request->session();
        $token = $session->get(self::SESSION_KEY);
        if (empty($token)) {
            $token = $this->generateToken();
            $session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    /**
     * 判断当前请求是否需要校验 CSRF 令牌
     */
    protected function needVerify(\app\common\basic\Request|Request $request): bool
    {
        $method = strtoupper($request->method());
        return in_array($method, $this->unsafeMethods, true);
    }

    /**
     * 校验请求携带的令牌与会话令牌一致
     * @return Response|null 校验失败返回 403 响应，成功返回 null
     */
    protected function verify(\app\common\basic\Request|Request $request, string $sessionToken): ?Response
    {
        $clientToken = $request->header('X-CSRF-TOKEN');
        if (empty($clientToken)) {
            $clientToken = $request->post('_token', '');
        }

        if ($clientToken === '' || !hash_equals($sessionToken, (string)$clientToken)) {
            return json([
                'code' => 403,
                'msg'  => 'CSRF 令牌校验失败，请刷新页面后重试',
                'data' => null,
            ])->withStatus(403)->withHeader('X-Csrf-Token', $sessionToken);
        }

        return null;
    }

    /**
     * 生成安全的随机令牌
     */
    protected function generateToken(): string
    {
        try {
            $bytes = random_bytes(self::TOKEN_LENGTH);
        } catch (\Exception) {
            $bytes = openssl_random_pseudo_bytes(self::TOKEN_LENGTH);
        }
        return bin2hex($bytes);
    }
}
