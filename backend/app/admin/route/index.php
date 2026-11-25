<?php

use app\admin\controller\LoginController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

/*
 * 无需授权的接口
 */
Route::group($app, function () {
    Route::any('/login', [LoginController::class, 'index'])->name('login');
    Route::any('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::any('/captcha', [LoginController::class, 'captcha'])->name('captcha');
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);