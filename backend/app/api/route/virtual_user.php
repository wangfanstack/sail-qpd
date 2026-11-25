<?php

use app\api\controller\VirtualUserController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

// 虚拟用户公共接口（无需登录鉴权）
Route::group($app, function () {
    Route::get('/user/latest', [VirtualUserController::class, 'latest']); // 最新注册用户列表与累计总用户数
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);
