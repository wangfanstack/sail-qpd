<?php

use app\admin\controller\RegionController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/region', function () {
        Route::any('', [RegionController::class, 'index'])->name('adminRegionList'); // 地区列表
        Route::any('/json', [RegionController::class, 'getJsonList'])->name('adminRegionJsonList');//地区json列表
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);