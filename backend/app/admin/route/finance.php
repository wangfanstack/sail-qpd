<?php

use app\admin\controller\finance\EarningsController;
use app\admin\controller\finance\PayRecordController;
use app\admin\controller\finance\PlatformChangeController;
use app\admin\controller\finance\ReconcileController;
use app\admin\controller\finance\RechargeController;
use app\admin\controller\finance\TransferController;
use app\admin\controller\finance\TransformController;
use app\admin\controller\finance\WaterController;
use app\admin\controller\finance\WithdrawController;
use app\admin\controller\pay\OfflineRecordController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/finance', function () {
        // 佣金
        Route::group('/earnings', function () {
            Route::any('', [EarningsController::class, 'index'])->name('adminEarningsList'); // 佣金列表
            Route::any('/detail', [EarningsController::class, 'detail'])->name('adminEarningsDetail'); // 佣金明细
        });
        // 兑换
        Route::any('/transform', [TransformController::class, 'index'])->name('adminTransformList'); // 兑换列表
        // 转账
        Route::any('/transfer', [TransferController::class, 'index'])->name('adminTransferList'); // 转账列表
        // 充值
        Route::group('/recharge', function () {
            Route::any('', [RechargeController::class, 'index'])->name('adminRechargeList'); // 充值列表
            Route::any('/edit', [RechargeController::class, 'edit'])->name('adminRechargeEdit'); // 审核
            Route::any('/save', [RechargeController::class, 'save'])->name('adminRechargeSave'); // 保存
            Route::any('/delete', [RechargeController::class, 'delete'])->name('adminRechargeDelete'); // 删除
        });
        // 提现
        Route::group('/withdraw', function () {
            Route::any('', [WithdrawController::class, 'index'])->name('adminWithdrawList'); // 提现列表
            Route::any('/edit', [WithdrawController::class, 'edit'])->name('adminWithdrawEdit'); // 审核
            Route::any('/save', [WithdrawController::class, 'save'])->name('adminWithdrawSave'); // 保存
            Route::any('/delete', [WithdrawController::class, 'delete'])->name('adminWithdrawDelete'); // 删除
            Route::post('/exportBatchTransfer', [WithdrawController::class, 'exportBatchTransfer'])->name('adminWithdrawExport'); // 导出待批量转账列表
            Route::post('/sync', [WithdrawController::class, 'sync'])->name('adminWithdrawSync'); // 汇付单主动查单
            Route::post('/resend', [WithdrawController::class, 'resend'])->name('adminWithdrawResend'); // 汇付单重发
            Route::post('/finish', [WithdrawController::class, 'finish'])->name('adminWithdrawFinish'); // 汇付单人工完结
            Route::get('/pauseStatus', [WithdrawController::class, 'pauseStatus'])->name('adminWithdrawPauseStatus'); // 自动打款开关状态
            Route::post('/pause', [WithdrawController::class, 'pause'])->name('adminWithdrawPause'); // 暂停/恢复自动打款
        });
        // 对账差异（php webman huifu:reconcile 产出）
        Route::group('/reconcile', function () {
            Route::any('', [ReconcileController::class, 'index'])->name('adminReconcileList'); // 对账差异列表
            Route::post('/close', [ReconcileController::class, 'close'])->name('adminReconcileClose'); // 关闭差异
        });
        // 后台增减
        Route::group('/platform/change', function () {
            Route::any('', [PlatformChangeController::class, 'index'])->name('adminPlatformChange'); // 后台增减列表
            Route::any('/add', [PlatformChangeController::class, 'add'])->name('adminPlatformChangeAdd'); // 增减
        });
        // 流水
        Route::any('/water', [WaterController::class, 'index'])->name('adminWaterList'); // 流水列表
        Route::group('/pay', function () {
            Route::get('', [PayRecordController::class, 'index'])->name('adminPayRecordList'); //支付记录
            Route::any('/check', [PayRecordController::class, 'check'])->name('adminCheckPayRecord'); //验证支付凭证
            Route::post('/syncQuery', [PayRecordController::class, 'syncQuery'])->name('adminSyncPayRecord'); //手动同步查单（异步通知丢失时补单）
        });
        // 线下收款记录
        Route::group('/pay/offline/record', function () {
            Route::any('', [OfflineRecordController::class, 'index'])->name('adminPayOfflineRecordList'); // 线下收款记录列表
            Route::any('/add', [OfflineRecordController::class, 'add'])->name('adminPayOfflineRecordAdd'); // 新增收款记录
            Route::any('/edit', [OfflineRecordController::class, 'edit'])->name('adminPayOfflineRecordEdit'); // 编辑
            Route::any('/save', [OfflineRecordController::class, 'save'])->name('adminPayOfflineRecordSave'); // 保存
            Route::any('/delete', [OfflineRecordController::class, 'delete'])->name('adminPayOfflineRecordDelete'); // 删除
        });
    });

})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);