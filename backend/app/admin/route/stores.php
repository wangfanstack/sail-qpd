<?php

use app\admin\controller\StoresController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/store', function () {
        Route::get('', [StoresController::class, 'index'])->name('adminStoreList');//商家管理
        Route::any('/edit', [StoresController::class, 'edit'])->name('adminStoreEdit'); // 编辑
        Route::any('/save', [StoresController::class, 'save'])->name('adminStoreSave'); // 保存
        Route::any('/verify', [StoresController::class, 'verify'])->name('adminStoreVerify'); // 审核
        Route::any('/cancel', [StoresController::class, 'cancel'])->name('adminStoreCancel'); // 撤销
        Route::any('/delete', [StoresController::class, 'delete'])->name('adminStoreDelete'); // 删除
        Route::get('/json', [StoresController::class, 'getJsonList'])->name('adminStoreJsonList');// json列表
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);