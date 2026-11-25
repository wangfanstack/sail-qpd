<?php

use app\admin\controller\user\AccountController;
use app\admin\controller\user\AddressController;
use app\admin\controller\user\AgentController;
use app\admin\controller\user\RelationController;
use app\admin\controller\user\UpgradeController;
use app\admin\controller\user\VirtualUserController;
use app\admin\controller\user\SignRecordsController;
use app\admin\controller\user\MarketChangeLogController;
use app\admin\controller\UsersController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/user', function () {
        Route::any('', [UsersController::class, 'index'])->name('adminUserList'); // 列表
        Route::any('/add', [UsersController::class, 'add'])->name('adminUserAdd'); // 添加
        Route::any('/edit', [UsersController::class, 'edit'])->name('adminUserEdit'); // 编辑
        Route::any('/reset', [UsersController::class, 'reset'])->name('adminUserReset'); // 重置密码
        Route::any('/modify', [UsersController::class, 'modify'])->name('adminUserAttribute'); // 属性修改
        Route::any('/bind', [UsersController::class, 'bind'])->name('adminUserBind'); // 绑定邀请人
        Route::any('/inviter', [UsersController::class, 'inviter'])->name('adminUserInviter'); // 查询邀请人信息
        Route::any('/delete', [UsersController::class, 'delete'])->name('adminUserDelete'); // 删除

        //代理列表
        Route::group('/agent', function () {
            Route::any('', [AgentController::class, 'index'])->name('adminAgentList'); // 列表
            Route::any('/add', [AgentController::class, 'add'])->name('adminAgentAdd'); // 添加
            Route::any('/edit', [AgentController::class, 'edit'])->name('adminAgentEdit'); // 编辑
            Route::any('/save', [AgentController::class, 'save'])->name('adminAgentSave'); // 保存
            Route::any('/verify', [AgentController::class, 'verify'])->name('adminAgentVerify'); // 审核
            Route::any('/cancel', [AgentController::class, 'cancel'])->name('adminAgentCancel'); // 撤销
            Route::any('/delete', [AgentController::class, 'delete'])->name('adminAgentDelete'); // 删除
        });
        // 虚拟用户列表
        Route::group('/virtual_user', function () {
            Route::any('', [VirtualUserController::class, 'index'])->name('adminVirtualUserList'); // 列表
            Route::any('/add', [VirtualUserController::class, 'add'])->name('adminVirtualUserAdd'); // 添加
            Route::any('/edit', [VirtualUserController::class, 'edit'])->name('adminVirtualUserEdit'); // 编辑
            Route::any('/save', [VirtualUserController::class, 'save'])->name('adminVirtualUserSave'); // 保存
            Route::any('/delete', [VirtualUserController::class, 'delete'])->name('adminVirtualUserDelete'); // 删除
            Route::any('/modify', [VirtualUserController::class, 'modify'])->name('adminVirtualUserAttribute'); // 属性修改(状态开关)
        });
        Route::group('/sign', function () {
            Route::get('/record', [SignRecordsController::class, 'index'])->name('adminUserSignRecord'); // 用户签到列表
        });
        // 市场轮换日志（佣金溯源）
        Route::group('/marketChangeLog', function () {
            Route::get('', [MarketChangeLogController::class, 'index'])->name('adminMarketChangeLog'); // 市场轮换日志列表
            Route::any('/rollback', [MarketChangeLogController::class, 'rollback'])->name('adminMarketChangeLogRollback'); // 撤回轮换数据
        });
    });
    Route::group('/relation', function () {
        Route::any('', [RelationController::class, 'index'])->name('adminUserRelationList'); // 列表
    });
    Route::group('/upgrade', function () {
        Route::any('', [UpgradeController::class, 'index'])->name('adminUserUpgradeList'); // 列表
    });
    Route::group('/address', function () {
        Route::any('', [AddressController::class, 'index'])->name('adminUserAddressList'); // 列表
    });
    Route::get('/account', [AccountController::class, 'index'])->name('adminAccountList'); //账户余额
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);