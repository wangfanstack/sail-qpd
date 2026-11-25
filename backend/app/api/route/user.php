<?php

use app\api\controller\LoginController;
use app\api\controller\user\AccountController;
use app\api\controller\user\AddressController;
use app\api\controller\user\AgentController;
use app\api\controller\user\BankController;
use app\api\controller\UsersController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::post('/login', [LoginController::class, 'index']); // 登录
    Route::post('/register', [UsersController::class, 'register']); // 注册
    Route::group('/password', function () {
        Route::post('/forget', [UsersController::class, 'forgetPassword']); // 找回登录密码
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);


Route::group($app, function () {
    Route::get('/logout', [LoginController::class, 'logout']); // 登录
    Route::group('/user', function () {
        Route::group('/address', function () {
            Route::get('/list', [AddressController::class, 'list']); // 地址列表
            Route::get('/info', [AddressController::class, 'info']); // 地址详情
            Route::post('/add', [AddressController::class, 'add']); // 添加地址
            Route::post('/edit', [AddressController::class, 'edit']); // 编辑地址
            Route::post('/delete', [AddressController::class, 'delete']); // 删除地址
            Route::post('/default', [AddressController::class, 'default']); // 设置默认地址
        });
        Route::group('/password', function () {
                Route::group('/safe', function () {
                    Route::post('/send', [UsersController::class, 'setSafePassword']); // 设置/修改安全密码
                });
                Route::group('/login', function () {
                    Route::post('/edit', [UsersController::class, 'editPassword']); // 修改登录密码
                });
        });
        Route::group('/bank', function () {
            Route::get('/list', [BankController::class, 'list']); // 提现信息列表
            Route::get('/info', [BankController::class, 'info']); // 提现信息详情
            Route::post('/add', [BankController::class, 'add']); // 添加提现信息
            Route::post('/edit', [BankController::class, 'edit']); // 编辑提现信息
            Route::post('/delete', [BankController::class, 'delete']); // 删除提现信息
            Route::get('/type', [BankController::class, 'payType']); // 获取提支付方式
        });
        Route::get('/info', [UsersController::class, 'userInfo']); // 用户个人信息
        Route::post('/edit', [UsersController::class, 'userEdit']); // 修改用户个人信息
        Route::get('/account', [AccountController::class, 'list']); // 用户账户信息
        Route::post('/bind', [UsersController::class, 'bind']); // 更改邀请人
        Route::get('/total', [UsersController::class, 'myTotal']); // 我的业绩信息
        Route::get('/direct', [UsersController::class, 'myDirect']); // 推荐列表
    });
    Route::group('/agent', function () {
        Route::get('/info', [AgentController::class, 'info']); // 个人代理信息
        Route::get('/list', [AgentController::class, 'list']); // 下级代理列表
        Route::post('/add', [AgentController::class, 'add']); // 添加代理
        //Route::post('/edit', [AgentController::class, 'edit']); // 设置理级代理比例
        //Route::post('/cancel', [AgentController::class, 'cancel']); // 撤销下级代理
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);