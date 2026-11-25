<?php

use app\api\controller\exam\ExamController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/exam', function () {
        Route::get('/config', [ExamController::class, 'config']);       // 考试配置
        Route::get('/questions', [ExamController::class, 'questions']); // 随机抽题
        Route::post('/submit', [ExamController::class, 'submit']);     // 提交答案
        Route::get('/passStatus', [ExamController::class, 'passStatus']); // 通过状态
        Route::get('/recordList', [ExamController::class, 'recordList']); // 考试记录列表
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
