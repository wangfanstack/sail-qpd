<?php


use app\api\controller\ShopController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

//授权接口
Route::group($app, function () {
    Route::group(function () {
        Route::group('/shop', function () {
            Route::post('/join', [ShopController::class, 'join']);//商家入驻申请
            Route::post('/reapply', [ShopController::class, 'reapply']);//商家入驻申请
            Route::get('/apply/info', [ShopController::class, 'applyInfo']);//商家入驻申请信息查询
            Route::get('/class', [ShopController::class, 'classInfo']);//获取商家分类
        });
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
