<?php

use app\admin\controller\distributor\DistributorAdminController;
use app\admin\controller\distributor\DistributorUnlockWhitelistController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/distributor', function () {
        Route::any('', [DistributorAdminController::class, 'index'])->name('adminDistributorList'); // 分销员申请列表
        Route::any('/detail', [DistributorAdminController::class, 'detail'])->name('adminDistributorDetail'); // 详情
        Route::post('/setDistributor', [DistributorAdminController::class, 'setDistributor'])->name('adminDistributorSet'); // 手动设置分销员

        // 解锁分销员白名单
        Route::any('/unlockWhitelist', [DistributorUnlockWhitelistController::class, 'index'])->name('adminUnlockWhitelistList'); // 白名单列表
        Route::get('/unlockWhitelist/searchUser', [DistributorUnlockWhitelistController::class, 'searchUser'])->name('adminUnlockWhitelistSearchUser'); // 搜索用户
        Route::post('/unlockWhitelist/add', [DistributorUnlockWhitelistController::class, 'add'])->name('adminUnlockWhitelistAdd'); // 新增/更新白名单
        Route::post('/unlockWhitelist/remove', [DistributorUnlockWhitelistController::class, 'remove'])->name('adminUnlockWhitelistRemove'); // 移除白名单
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
