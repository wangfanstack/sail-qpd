<?php

use app\admin\controller\utils\ConfigController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/aliyun', function () {
        Route::get('/sts', [\app\admin\controller\utils\AliyunController::class, 'sts'])->name('adminAliyunSts'); // 阿里云临时访问凭据
    });
    Route::group('/config', function () {
        Route::get('/arr', [ConfigController::class, 'arrayConfig'])->name('adminArrayConfig');
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);