<?php

use app\api\controller\YuankangController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

// 圆康 AI（需用户鉴权）
Route::group($app, function () {
    Route::get('/yyuan/entry', [YuankangController::class, 'entry'])->name('apiYuankangEntry'); // 获取圆康 AI 入口（一次性登录码）
    Route::post('/yyuan/entry', [YuankangController::class, 'entry'])->name('apiYuankangEntryPost'); // 同上，兼容 POST
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
