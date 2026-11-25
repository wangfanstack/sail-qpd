<?php

use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/aliyun', function () {
        Route::get('/sts', [\app\api\controller\utils\AliyunController::class, 'sts'])->name('apiAliyunSts'); // 阿里云临时访问凭据
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);