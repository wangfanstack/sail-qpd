<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/19
 * Time: 9:16
 */

namespace app\middleware;

use app\admin\service\AdminAuthService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class AuthRoleCheck implements MiddlewareInterface
{
    use \app\common\traits\JumpTrait;

    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        $this->verifyAuth($request);
        return $handler($request);
    }

    public function verifyAuth(Request $request)
    {
        $currentController = $request->parseControllerPath();
        $currentNode = $request->parseActionPath();

        if ($request->app) {
            $appConfig = config($request->app); // 读取指定应用的配置
            // 验证登录
            if (!in_array($currentController, $appConfig['no_login_controller']) &&
                !in_array($currentNode, $appConfig['no_login_node'])) {
                empty($request->admin) && $this->error('登录已过期，请重新登录', ['target' => '_parent'],
                    route('login'));
            }
            // 验证权限
            if (!in_array($currentController, $appConfig['no_auth_controller']) &&
                !in_array($currentNode, $appConfig['no_auth_node'])) {
                $authService = new AdminAuthService($request->admin);
                $check = $authService->checkAuth($request->route->getName(), $request->method());
                !$check && $this->error('无权限访问');
            }
        }

    }
}