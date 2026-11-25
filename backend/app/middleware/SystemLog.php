<?php


namespace app\middleware;

use app\admin\service\AdminTokenService;
use app\admin\service\system\AdminLogService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 系统操作日志中间件
 * Class SystemLog
 * @package app\admin\middleware
 */
class SystemLog implements MiddlewareInterface
{
    /**
     * 敏感信息字段，日志记录时需要加密
     * @var array
     */
    protected $sensitiveParams = [
        'password',
        'safe_password'
    ];

    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        $params = $request->post();
        if (isset($params['s'])) {
            unset($params['s']);
        }
        foreach ($params as $key => $val) {
            in_array($key, $this->sensitiveParams) && $params[$key] = "***********";
        }
        $method = strtolower($request->method());
        $url = $request->route->getPath();
        $useragent = $request->header('User-Agent');


            try {
            if ($request->isAjax()) {
                if (in_array($method, ['post', 'put', 'delete'])) {
                    if (!empty($params)) {
                        $content = json_encode($params, JSON_UNESCAPED_UNICODE);
                    } else {
                        $content = $request->queryString();
                    }
                    $service = new AdminTokenService();
                    $token = $service->getRequestToken($request);
                    $admin = [];
                    if (!empty($token)) {
                        try {
                            $admin = $service->parseToken($token) ?? [];
                        } catch (\Exception $ex) {
                            // 忽略解析token错误
                        }
                    }

                    $ip = $request->getRealIp();
                    // 截断 User-Agent 字符串以适应数据库 varchar(255) 列限制
                    $useragent = mb_substr($useragent ?? '', 0, 255);
                    $data = [
                        'admin_id' => $admin['id'] ?? '',
                        'admin_name' => $admin['name'] ?? '',
                        'url' => $url,
                        'method' => $method,
                        'ip' => $ip,
                        'content' => $content,
                        'useragent' => $useragent,
                        'create_time' => time(),
                    ];
                    (new AdminLogService())->add($data);
                }
            }
        } catch (\Exception $e) {
            // 忽略所有日志记录错误，防止影响正常请求
        }
        return $handler($request);
    }

}