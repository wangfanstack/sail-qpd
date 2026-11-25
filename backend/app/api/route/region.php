<?php

use app\api\controller\RegionController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/region', function () {
        Route::get('/list', [RegionController::class, 'list']); // 区域列表
        Route::get('/seat', [RegionController::class, 'seat']); // 根据坐标获取区域编码
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);