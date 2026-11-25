<?php

use app\api\controller\finance\RechargeController;
use app\api\controller\finance\TransferController;
use app\api\controller\finance\WaterController;
use app\api\controller\finance\EarningsController;
use app\api\controller\finance\WithdrawController;
use app\api\controller\finance\WithdrawAccountController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/finance', function () {
        Route::get('/list', [WaterController::class, 'list']); // 流水列表
        Route::get('/type', [WaterController::class, 'type']); // 流水类型
        Route::group('/earnings', function () {
            Route::get('/list', [EarningsController::class, 'list']); // 收益明细
            Route::get('/class', [EarningsController::class, 'classList']); // 奖金类型
            Route::get('/exType', [EarningsController::class, 'exTypeList']); // 操作类型
        });
    });
    Route::get('/account/config', [WaterController::class, 'config']); // 账户配置
    //转账
    Route::group('/transfer', function () {
        Route::get('/list', [TransferController::class, 'transferList']);//转账记录
        Route::post('/save', [TransferController::class, 'transferSend']);//转账
    });
    //充值
    Route::group('/recharge', function () {
        Route::get('/page', [RechargeController::class, 'page']);//充值页面
        Route::get('/list', [RechargeController::class, 'list']);//充值记录
        Route::post('/add', [RechargeController::class, 'add']);//充值
    });
    //提现
    Route::group('/with', function () {
        Route::get('/list', [WithdrawController::class, 'index']);//提现记录
        Route::post('/add', [WithdrawController::class, 'add']);//提现功能
    });
    //收款信息（静默开户/入驻/换卡；对外不出现第三方字样）
    Route::group('/withdraw/account', function () {
        Route::get('/status', [WithdrawAccountController::class, 'status']);//收款信息状态
        Route::post('/bind', [WithdrawAccountController::class, 'bind']);//提交资料
        Route::get('/audit', [WithdrawAccountController::class, 'audit']);//审核状态查询
        Route::post('/change-card', [WithdrawAccountController::class, 'changeCard']);//换卡
        Route::post('/retry', [WithdrawAccountController::class, 'retry']);//失败重提
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);