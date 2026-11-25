<?php


use app\api\controller\SignController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');


//授权接口
Route::group($app, function () {
    Route::group('/sign', function () {
        Route::get('/page', [SignController::class, 'info']); // 签到页面
        Route::get('/list', [SignController::class, 'signList']); // 列表
        Route::get('/qrcode', [SignController::class, 'getQrcode']); // 获取二维码
        Route::post('/check', [SignController::class, 'checkSignQrcode']); // 验证签到二维码
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
