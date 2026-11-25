<?php


use app\admin\controller\pay\PaymentController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    // 系统配置
    Route::group('/pay', function () {
        // 支付方式
        Route::group('/payment', function () {
            Route::any('', [PaymentController::class, 'index'])->name('adminPayPaymentList');// 列表
            Route::any('/add', [PaymentController::class, 'add'])->name('adminPayPaymentAdd'); // 添加
            Route::any('/edit', [PaymentController::class, 'edit'])->name('adminPayPaymentEdit'); // 编辑
            Route::any('/save', [PaymentController::class, 'save'])->name('adminPayPaymentSave'); // 保存
            Route::any('/delete', [PaymentController::class, 'delete'])->name('adminPayPaymentDelete'); // 删除
            Route::post('/modify', [PaymentController::class, 'modify'])->name('adminPayPaymentAttribute'); // 属性修改
            Route::get('/getPaymentName', [PaymentController::class, 'getPaymentName'])->name('adminPayPaymentName'); // 获取json支付方式名称
            Route::get('/coin', [PaymentController::class, 'getPaymentCoin'])->name('adminPayPaymentCoin'); // 获取币种名称
        });
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);