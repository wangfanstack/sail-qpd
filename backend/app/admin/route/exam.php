<?php

use app\admin\controller\exam\ExamController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    // 考试系统
    Route::group('/exam', function () {
        Route::any('', [ExamController::class, 'index'])->name('adminExamList'); // 题目列表
        Route::any('/add', [ExamController::class, 'add'])->name('adminExamAdd'); // 添加题目
        Route::any('/edit', [ExamController::class, 'edit'])->name('adminExamEdit'); // 编辑题目
        Route::any('/save', [ExamController::class, 'save'])->name('adminExamSave'); // 保存题目
        Route::any('/modify', [ExamController::class, 'modify'])->name('adminExamAttribute'); // 修改题目字段（状态等）
        Route::any('/delete', [ExamController::class, 'delete'])->name('adminExamDelete'); // 删除题目
        Route::get('/config', [ExamController::class, 'config'])->name('adminExamConfig'); // 考试配置
        Route::post('/config', [ExamController::class, 'config'])->name('adminExamConfigSave'); // 考试配置提交
        Route::any('/records', [ExamController::class, 'records'])->name('adminExamRecords'); // 考试记录
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);