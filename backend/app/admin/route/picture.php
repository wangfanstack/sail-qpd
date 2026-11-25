<?php

use app\admin\controller\PictureController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/picture', function () {
        Route::any('', [PictureController::class, 'index'])->name('adminPictureList'); // 图片列表
        Route::any('/add', [PictureController::class, 'add'])->name('adminPictureAdd'); // 添加
        Route::any('/edit', [PictureController::class, 'edit'])->name('adminPictureEdit'); // 编辑
        Route::any('/save', [PictureController::class, 'save'])->name('adminPictureSave'); // 保存
        Route::any('/modify', [PictureController::class, 'modify'])->name('adminPictureAttribute'); // 属性修改
        Route::any('/delete', [PictureController::class, 'delete'])->name('adminPictureDelete'); // 删除
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);