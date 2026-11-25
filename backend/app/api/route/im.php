<?php

use app\api\controller\ImController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

// IM 服务（需用户鉴权）
Route::group($app, function () {
    Route::get('/im/silent-login', [ImController::class, 'silentLogin'])->name('apiImSilentLogin'); // IM 无感登录（商户同步用户）
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
