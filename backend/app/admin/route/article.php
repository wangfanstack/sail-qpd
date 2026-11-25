<?php

use app\admin\controller\ArticleController;
use app\admin\controller\ArticleTypeController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/article', function () {
        Route::any('', [ArticleController::class, 'index'])->name('adminArticleList'); // 文章列表
        Route::any('/add', [ArticleController::class, 'add'])->name('adminArticleAdd'); // 添加
        Route::any('/edit', [ArticleController::class, 'edit'])->name('adminArticleEdit'); // 编辑
        Route::any('/save', [ArticleController::class, 'save'])->name('adminArticleSave'); // 保存
        Route::any('/modify', [ArticleController::class, 'modify'])->name('adminArticleAttribute'); // 属性修改
        Route::any('/delete', [ArticleController::class, 'delete'])->name('adminArticleDelete'); // 删除
        Route::group('/type', function () {
            Route::any('', [ArticleTypeController::class, 'index'])->name('adminArticleTypeList'); // 文章类型列表
            Route::any('/add', [ArticleTypeController::class, 'add'])->name('adminArticleTypeAdd'); // 添加
            Route::any('/edit', [ArticleTypeController::class, 'edit'])->name('adminArticleTypeEdit'); // 编辑
            Route::any('/save', [ArticleTypeController::class, 'save'])->name('adminArticleTypeSave'); // 保存
            Route::any('/modify', [ArticleTypeController::class, 'modify'])->name('adminArticleTypeAttribute'); // 属性修改
            Route::any('/delete', [ArticleTypeController::class, 'delete'])->name('adminArticleTypeDelete'); // 删除
            Route::any('/json',
                [ArticleTypeController::class, 'getJsonList'])->name('adminArticleTypeJsonList'); // 文章类型列表
        });
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);