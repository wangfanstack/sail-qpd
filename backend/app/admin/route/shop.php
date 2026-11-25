<?php

use app\admin\controller\shop\ShopController;
use app\admin\controller\shop\AccountController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/shop', function () {
        Route::get('', [ShopController::class, 'index'])->name('adminShopList');//商家管理
        Route::get('/account', [AccountController::class, 'accountList'])->name('shopAccountList'); //账户余额
        Route::get('/json', [ShopController::class, 'getJsonList'])->name('adminShopJsonList');// json列表
        Route::any('/add', [ShopController::class, 'add'])->name('adminShopAdd');//添加
        Route::any('/check', [ShopController::class, 'check'])->name('adminShopCheck');//审核
        Route::any('/modify', [ShopController::class, 'modify'])->name('adminShopAttribute');//属性修改
        Route::any('/delete', [ShopController::class, 'delete'])->name('adminShopDelete');//删除
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);