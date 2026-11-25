<?php

namespace app\middleware;

use app\common\service\ApiTokenService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 可选登录态解析（公开接口专用）
 *
 * 与 ApiTokenCheck 的区别：不强制登录。
 * - 携带有效 token：解析并注入 $request->user（beforeAction/initialize 即可拿到 uid），并自动续期；
 * - 未携带 / token 失效 / Redis 异常：一律按匿名放行（不抛 10000），保证公开接口始终可访问。
 *
 * 背景：公开接口（如 /api/course/detail、/api/course/list）不在 ApiTokenCheck 组内，
 * 若不解析 token，$this->userId 恒为 0，会出现「已购买/已解锁用户仍显示未解锁、收藏状态丢失」等问题。
 *
 * ⚠️ 路由挂载顺序约定（勿改）：必须与本项目其它 route 文件一致，写在同一个数组且位于 ActionHook 之前：
 *   ->middleware([ApiTokenOptional::class, \Webman\ActionHook\ActionHook::class])
 * 框架会反转后执行，保证本中间件先于 ActionHook 执行，initialize() 才能读到注入的 user。
 */
class ApiTokenOptional implements MiddlewareInterface
{
    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        try {
            $service = new ApiTokenService();
            $token = $service->getRequestToken($request);
            if (!empty($token)) {
                // isAuth=false：token 不存在/已过期返回空数组而不是抛异常（公开接口必须可浏览）
                $user = $service->parseToken($token, false);
                if (!empty($user['id'])) {
                    // 与 ApiTokenCheck 一致：后台强制下线的用户不再注入登录态
                    $kicked = \support\Redis::get($service->getKickedKey($user['id']));
                    if (empty($kicked)) {
                        $request->user = $user;
                        $service->renewalToken($token);
                    } else {
                        $service->delToken($token);
                    }
                }
            }
        } catch (\Throwable $e) {
            // 仅兜住 token 解析异常（如 Redis 抖动），按匿名放行；不能影响公开接口可用性
        }

        // handler 必须在 try 之外调用：只兜 token 解析，绝不吞业务异常
        return $handler($request);
    }
}
