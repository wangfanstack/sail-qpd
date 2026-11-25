<?php

use app\api\controller\distributor\DistributorController;
use app\api\controller\distributor\DistributorSignController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/distributor', function () {
        Route::get('/status', [DistributorController::class, 'status']);           // 分销员入驻状态（含签署/重签字段）
        Route::post('/sign', [DistributorController::class, 'sign']);           // 【旧接口·过渡期】返回引导错误，不做写入
        Route::post('/training', [DistributorController::class, 'training']);     // 完成培训学习
        Route::get('/exam/config', [DistributorController::class, 'examConfig']);     // 考试配置
        Route::get('/exam/questions', [DistributorController::class, 'examQuestions']); // 考试题目
        Route::post('/exam/submit', [DistributorController::class, 'examSubmit']);      // 提交考试
        Route::get('/exam/result', [DistributorController::class, 'examResult']);     // 考试结果
        Route::post('/register', [DistributorController::class, 'register']);     // 注册为分销员
        Route::post('/quickRegister', [DistributorController::class, 'quickRegister']); // 解锁白名单用户一键成为分销员

        // ===== 电子签署（e签宝，v3.2）=====
        Route::post('/sign/create', [DistributorSignController::class, 'create']);  // 创建/获取签署链接（首次+重签共用）
        Route::get('/sign/status', [DistributorSignController::class, 'status']);   // 查询签署状态（refresh=1 主动对账）
        Route::get('/sign/file', [DistributorSignController::class, 'file']);       // 获取已签协议（短期签名 URL，限本人）
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
