<?php


use app\api\controller\StoresController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');
Route::group($app, function () {
    Route::get('/store/list', [StoresController::class, 'list']); // 获取门店列表
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);

//授权接口
Route::group($app, function () {
    Route::group('/store', function () {
        Route::get('/info', [StoresController::class, 'info']); // 门店信息
        Route::post('/add', [StoresController::class, 'add']); // 申请门店
        Route::get('/members', [StoresController::class, 'members']); // 获取门店列表
        Route::get('/mOrders', [StoresController::class, 'orderList']); // 获取门店订单列表
        Route::get('/order/info', [StoresController::class, 'orderInfo']);//门店订单详情
        Route::post('/order/use', [StoresController::class, 'usedOrder']);//门店订单使用
        Route::get('/sign/list', [StoresController::class, 'signList']); // 获取门店会员签到记录
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
