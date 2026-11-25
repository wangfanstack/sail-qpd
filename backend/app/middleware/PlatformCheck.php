<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/31
 * Time: 18:03
 */

namespace app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/*
 * 平台来源检查
 */

class PlatformCheck implements MiddlewareInterface
{
    use \app\common\traits\JumpTrait;

    public function process(\app\common\basic\Request|Request $request, callable $handler): Response
    {
        // 平台标识优先级更高
        if ($request->header('platform')) {
            $platform = $request->header('platform');
        } else {
            $platform = $request->getPlatform();
            switch ($platform) {
                case 'h5':
                    $platform = 2;
                    break;
                case 'app':
                    $platform = 0;
                    break;
                case 'mpapp':
                    $platform = 1;
                    break;
                case 'wxapp':
                    $platform = 2;
                    break;
                default:
                    $platform = 0;
            }
        }
        $request->platform = $platform;
        return $handler($request);
    }
}