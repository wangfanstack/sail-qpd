<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/19
 * Time: 9:16
 */

namespace app\middleware;

use app\common\exceptions\AppException;
use app\common\service\ApiTokenService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class ApiTokenCheck implements MiddlewareInterface
{
    use \app\common\traits\JumpTrait;

    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        try {
            $service = new ApiTokenService();
            $token = $service->getRequestToken($request);
            if (empty($token)) {
                $this->noLogin();
            }
            $user = $service->parseToken($token);
            if (empty($user)) {
                $this->noLogin();
            }
            // 校验踢出标记：admin 后台通过 exitByFreezeUid 强制下线时会写入 user_kicked:{uid}
            // 确保 Redis Token 删除失败时仍有第二道防线拦截
            if (!empty($user['id'])) {
                $kickTime = \support\Redis::get($service->getKickedKey($user['id']));
                if (!empty($kickTime)) {
                    $service->delToken($token); // 清理残留的 Redis Token
                    $this->noLogin();
                }
            }
            // token续期
            $service->renewalToken($token);
        } catch (AppException $exception) {
            return res()->setCode($exception->getCode())->fail($exception->getMessage())->response();
        }

        // 中间件赋值
        $request->user = $user;

        return $handler($request);
    }

    public function noLogin()
    {
        throw new AppException('授权凭据不存在或已过期，请重新登录', 10000);
    }
}