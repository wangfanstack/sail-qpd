<?php

use app\api\controller\callback\VodController;
use app\api\controller\course\CourseController;
use app\middleware\ApiTokenCheck;
use app\middleware\ApiTokenOptional;
use Webman\Route;

$app = '/' . config('api.app_alias', 'api');

Route::group($app, function () {
    /**
     * 课程模块用户端路由
     * 公开：分类/列表/详情/排行榜/Banner/他们也在学/评论列表
     * 登录：播放/进度/我的课程/学习积分/浏览/订单/课程包/开班课/评论操作/收藏
     *
     * 注意：中间件书写顺序约定（勿改动）。
     * ActionHook 与 ApiTokenCheck 必须写在同一个 middleware 数组里，顺序固定为
     * [ApiTokenCheck, ActionHook]（与本项目其它 route 文件保持一致）。
     * 原因：框架对数组入参会先 array_reverse（RouteObject::middleware），getMiddleware 再 reverse 一次，
     * 最终由 array_reduce 决定「数组末位为最外层、最先执行」。写成同数组 [ApiTokenCheck, ActionHook] 时，
     * 实际执行顺序为 ApiTokenCheck -> ActionHook，beforeAction/initialize 才能读到中间件注入的 request->user。
     * 若把 ActionHook 挂外层组、ApiTokenCheck 挂内层组（ApiTokenCheck 先注册），
     * ActionHook 会先执行，initialize() 读到的 request->user 为空，$this->userId 恒为 0，
     * 所有登录接口都会误报 40101「请先登录」。
     */

    // ---------------- 公开接口（仅控制器钩子，无需登录） ----------------
    Route::group(function () {
        Route::get('/course/category/list', [CourseController::class, 'categoryList']);
        Route::get('/course/list', [CourseController::class, 'list']);
        Route::get('/course/detail', [CourseController::class, 'detail']);
        Route::get('/course/ranking', [CourseController::class, 'ranking']);
        Route::get('/course/banner', [CourseController::class, 'banner']);
        Route::get('/course/learn/peers', [CourseController::class, 'learnPeers']);
        Route::get('/course/comment/list', [CourseController::class, 'commentList']);
    })->middleware([
        ApiTokenOptional::class,
        \Webman\ActionHook\ActionHook::class
    ]);

    // ---------------- 系统回调（无用户鉴权，仅阿里云回调签名校验） ----------------
    // 在 VOD 控制台「回调设置」配置该地址：/api/course/vod/callback
    Route::post('/course/vod/callback', [VodController::class, 'courseVod'])
        ->name('apiCourseVodCallback')
        ->middleware([
            \Webman\ActionHook\ActionHook::class
        ]);

    // ---------------- 登录接口 ----------------
    Route::group(function () {
        // 播放与学习
        Route::get('/course/play/info', [CourseController::class, 'playInfo']);
        Route::post('/course/progress/report', [CourseController::class, 'progressReport']);
        Route::get('/course/learn/overview', [CourseController::class, 'learnOverview']);
        Route::get('/course/points/list', [CourseController::class, 'pointsList']);
        Route::get('/course/browse/list', [CourseController::class, 'browseList']);
        Route::get('/course/voucher/list', [CourseController::class, 'voucherList']);
        Route::get('/course/voucher/count', [CourseController::class, 'voucherCount']);
        // 购买
        Route::post('/course/order/create', [CourseController::class, 'orderCreate']);
        Route::post('/course/order/pay', [CourseController::class, 'orderPay']);
        Route::get('/course/order/list', [CourseController::class, 'orderList']);
        Route::get('/course/order/detail', [CourseController::class, 'orderDetail']);
        Route::post('/course/order/cancel', [CourseController::class, 'orderCancel']);
        Route::post('/course/order/delete', [CourseController::class, 'orderDelete']);
        // 课程包兑换
        Route::post('/course/package/redeem', [CourseController::class, 'packageRedeem']);
        Route::get('/course/package/records', [CourseController::class, 'packageRecords']);
        // 开班课
        Route::get('/course/class/list', [CourseController::class, 'classList']);
        // 评论操作
        Route::post('/course/comment/add', [CourseController::class, 'commentAdd']);
        Route::post('/course/comment/delete', [CourseController::class, 'commentDelete']);
        // 收藏
        Route::post('/course/favorite/add', [CourseController::class, 'favoriteAdd']);
        Route::post('/course/favorite/cancel', [CourseController::class, 'favoriteCancel']);
        Route::get('/course/favorite/list', [CourseController::class, 'favoriteList']);
        Route::get('/course/favorite/check', [CourseController::class, 'favoriteCheck']);
        Route::post('/course/favorite/clear', [CourseController::class, 'favoriteClear']);
        // 兼容旧进度同步
        Route::post('/course/syncProgress', [CourseController::class, 'syncProgress']);
    })->middleware([
        ApiTokenCheck::class,
        \Webman\ActionHook\ActionHook::class
    ]);
});