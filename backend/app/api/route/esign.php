<?php

use app\api\controller\esign\EsignNotifyController;
use Webman\Route;

/**
 * e签宝回调路由（免登录鉴权）
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §8
 *
 * ⚠️ 本组**只挂 ActionHook，不挂 ApiTokenCheck**（与 app/api/route/pay.php 的回调组一致）：
 *    回调来源校验由控制器内的「IP 白名单 + HMAC-SHA256 验签」承担，不走用户 Token。
 */
$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/esign', function () {
        // e签宝签署回调（验签 + 幂等）
        Route::post('/notify', [EsignNotifyController::class, 'notify'])->name('apiEsignNotify');
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);
