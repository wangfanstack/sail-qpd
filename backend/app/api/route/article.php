<?php

use app\api\controller\article\ArticleController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/article', function () {
        Route::any('/text', [ArticleController::class, 'text']); // 单页文本数据
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);


Route::group($app, function () {
    Route::group('/article', function () {
        Route::get('/type', [ArticleController::class, 'articleTypeList']); // 资讯类型列表
        Route::get('/details', [ArticleController::class, 'articleDetails']); // 公告详情
        Route::get('/list', [ArticleController::class, 'articleList']); // 公告列表
        Route::post('/set/readed', [ArticleController::class, 'articleSetReaded']); // 设置已读
        Route::get('/unread', [ArticleController::class, 'articleUnread']); // 未读数量
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);