<?php

use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/wechat', function () {
        Route::group('/officialAccount', function () {
            Route::get('/oauth', [\app\api\controller\wechat\WeChatController::class, 'officialAccountAuth']); // 微信公众号登录
        });
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);