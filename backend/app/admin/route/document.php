<?php

use app\admin\controller\document\DocumentController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/document', function () {
        Route::any('', [DocumentController::class, 'index'])->name('adminDocumentList'); // 文档已读记录
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
