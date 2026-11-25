<?php

use app\admin\controller\setting\VirtualUserSettingController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

// 虚拟用户设置（后台独立设置页）
Route::group($app, function () {
    Route::group('/virtual-user', function () {
        Route::any('/setting', [VirtualUserSettingController::class, 'index'])->name('adminVirtualUserSetting');
        Route::post('/setting/save', [VirtualUserSettingController::class, 'save'])->name('adminVirtualUserSettingSave');
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
