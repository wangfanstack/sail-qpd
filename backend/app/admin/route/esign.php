<?php

use app\admin\controller\esign\EsignSignFlowController;
use Webman\Route;

/**
 * 电子签署后台路由
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §17
 *
 * ⚠️ 每个路由的 `->name()` 即权限码，须在 `system_menus` 表中登记，否则
 *    `AuthRoleCheck` 中间件会返回「无权限访问」。
 *    其中 `adminEsignFlowIdcard` / `adminEsignFlowFile` 涉及身份证号明文与已签文件，
 *    应**单独授权**给极少数角色（每次查看均写审计日志）。
 */
$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/esign', function () {
        // 签署记录
        Route::any('/flow', [EsignSignFlowController::class, 'index'])->name('adminEsignFlowList');
        Route::any('/flow/detail', [EsignSignFlowController::class, 'detail'])->name('adminEsignFlowDetail');
        Route::post('/flow/reissue', [EsignSignFlowController::class, 'reissue'])->name('adminEsignFlowReissue');
        Route::post('/flow/reconcile', [EsignSignFlowController::class, 'reconcile'])->name('adminEsignFlowReconcile');
        // 敏感查看（独立权限 + 强制审计）
        Route::get('/flow/file', [EsignSignFlowController::class, 'file'])->name('adminEsignFlowFile');
        Route::get('/flow/idcard', [EsignSignFlowController::class, 'idcard'])->name('adminEsignFlowIdcard');

        // 重签管理
        Route::any('/resign', [EsignSignFlowController::class, 'resign'])->name('adminEsignResignList');
        Route::any('/resign/stats', [EsignSignFlowController::class, 'resignStats'])->name('adminEsignResignStats');
        Route::post('/resign/mark', [EsignSignFlowController::class, 'resignMark'])->name('adminEsignResignMark');
        Route::post('/resign/cancel', [EsignSignFlowController::class, 'resignCancel'])->name('adminEsignResignCancel');

        // 协议豁免（D11 / D14）
        Route::any('/exempt', [EsignSignFlowController::class, 'exempt'])->name('adminEsignExemptList');
        Route::post('/exempt/set', [EsignSignFlowController::class, 'exemptSet'])->name('adminEsignExemptSet');
        Route::get('/user/search', [EsignSignFlowController::class, 'userSearch'])->name('adminEsignUserSearch');

        // 模板缓存刷新（运营改模板后必点）
        Route::post('/template/refresh', [EsignSignFlowController::class, 'templateRefresh'])->name('adminEsignTemplateRefresh');
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
