<?php

use app\api\controller\IndexController;
use app\api\controller\PictureController;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    Route::group('/captcha', function () {
        Route::any('/get', [IndexController::class, 'getCaptcha']);//获取验证码图片
        Route::any('/check', [IndexController::class, 'checkCaptcha']);//验证图片验证码
    });
    Route::group('/code', function () {
        Route::get('/sendSms', [IndexController::class, 'sendSms']); // 发送手机短信
    });
    Route::group('/home', function () {
        Route::get('/category', [IndexController::class, 'homeCategory']); // 首页分类
    });
    Route::group('/picture', function () {
        Route::get('', [PictureController::class, 'pictureList']); // 轮播图列表
    });
    Route::group('/dns', function () {
        Route::get('', [IndexController::class, 'getLink']); // 获取下载地址
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);


