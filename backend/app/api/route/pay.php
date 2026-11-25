<?php

use app\api\controller\pay\PayController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

//授权接口
Route::group($app, function () {
    Route::group(function () {
        Route::group('/pay', function () {
//            Route::post('', [PayController::class, 'pay']);
            Route::get('/payment', [PayController::class, 'payment']);//支付方式
            Route::post('/submit', [PayController::class, 'submit']);//支付提交
            Route::post('/voucher', [PayController::class, 'voucher']);//支付提交 汇款支付
//            Route::get('/bank_info', [PayController::class, 'bankInfo']);//对公账户
            Route::get('/status', [PayController::class, 'status']); //支付结果查询
        });
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);

// 支付回调接口（无需用户认证，需支付平台签名验证）
Route::group($app, function () {
    Route::get('/pay/notify/jainPay', [PayController::class, 'jainPayNotify']);
    Route::post('/pay/notify/wechat', [PayController::class, 'wechatNotify'])->name('apiWeChatPaymentNotify');
    Route::post('/pay/notify/wechat-v3', [PayController::class, 'wechatV3Notify'])->name('apiWeChatPaymentNotifyV3');
    Route::post('/pay/notify/alipay', [PayController::class, 'alipayNotify']);
    Route::post('/pay/notify/huifu', [PayController::class, 'huifuNotify']);
    Route::post('/pay/notify/huifu-cashier', [PayController::class, 'huifuCashierNotify']);
    // 汇付出款（余额支付/取现）回调：单独入口，按 finance_withdraw 反查，勿与收款混用
    Route::post('/pay/notify/huifu-payout', [PayController::class, 'huifuPayoutNotify']);
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);
