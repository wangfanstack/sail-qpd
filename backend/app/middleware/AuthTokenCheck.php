<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/19
 * Time: 9:16
 */

namespace app\middleware;

use app\admin\service\AdminTokenService;
use app\common\exceptions\AppException;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class AuthTokenCheck implements MiddlewareInterface
{
    use \app\common\traits\JumpTrait;

    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        try {
            $service = new AdminTokenService();
            $token = $service->getRequestToken($request);
            if (empty($token)) {
                $this->exitLogin();
            }
            $admin = $service->parseToken($token);
            if (empty($admin)) {
                $this->exitLogin();
            }
            // token续期
            $service->renewalToken($token);
        } catch (AppException $exception) {
            $this->exitLogin();
        }

        // 中间件赋值
        $request->admin = $admin;

        return $handler($request);
    }

    public function exitLogin()
    {
        $this->error('登录已过期，请重新登录', ['target' => '_parent'], route('login'));
    }
}