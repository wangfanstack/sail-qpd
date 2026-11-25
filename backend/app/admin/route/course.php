<?php

use app\admin\controller\course\CourseController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    // 培训课程管理
    Route::group('/course', function () {
        Route::any('', [CourseController::class, 'index'])->name('adminCourseList');
        Route::any('/add', [CourseController::class, 'add'])->name('adminCourseAdd');
        Route::any('/edit', [CourseController::class, 'edit'])->name('adminCourseEdit');
        Route::any('/save', [CourseController::class, 'save'])->name('adminCourseSave');
        Route::any('/modify', [CourseController::class, 'modify'])->name('adminCourseAttribute');
        Route::any('/delete', [CourseController::class, 'delete'])->name('adminCourseDelete');

        // 分类管理
        Route::any('/category/list', [CourseController::class, 'categoryList'])->name('adminCourseCategoryList');
        Route::any('/category/add', [CourseController::class, 'categoryAdd'])->name('adminCourseCategoryAdd');
        Route::any('/category/save', [CourseController::class, 'categorySave'])->name('adminCourseCategorySave');
        Route::any('/category/modify', [CourseController::class, 'categoryModify'])->name('adminCourseCategoryAttr');
        Route::any('/category/delete', [CourseController::class, 'categoryDelete'])->name('adminCourseCategoryDelete');

        // 章节管理
        Route::any('/chapter/list', [CourseController::class, 'chapterList'])->name('adminCourseChapterList');
        Route::any('/chapter/add', [CourseController::class, 'chapterAdd'])->name('adminCourseChapterAdd');
        Route::any('/chapter/save', [CourseController::class, 'chapterSave'])->name('adminCourseChapterSave');
        Route::any('/chapter/delete', [CourseController::class, 'chapterDelete'])->name('adminCourseChapterDelete');

        // 视频管理
        Route::any('/video/list', [CourseController::class, 'videoList'])->name('adminCourseVideoList');
        Route::any('/video/add', [CourseController::class, 'videoAdd'])->name('adminCourseVideoAdd');
        Route::any('/video/save', [CourseController::class, 'videoSave'])->name('adminCourseVideoSave');
        Route::any('/video/sync', [CourseController::class, 'videoSync'])->name('adminCourseVideoSync');
        Route::any('/video/sync-vod', [CourseController::class, 'videoSyncVod'])->name('adminCourseVideoSyncVod');
        Route::any('/video/search-vod', [CourseController::class, 'videoSearchVod'])->name('adminCourseVideoSearchVod');
        // 单条重截首帧封面（覆盖已有封面）
        Route::any('/video/snapshot', [CourseController::class, 'videoSnapshot'])->name('adminCourseVideoSnapshot');

        // 商品搜索（关联商品 / 课程包关联商品 选择弹层）
        Route::any('/goods/search', [CourseController::class, 'goodsSearch'])->name('adminCourseGoodsSearch');
        Route::any('/video/delete', [CourseController::class, 'videoDelete'])->name('adminCourseVideoDelete');
        // 视频上传：签发 / 刷新 VOD 直传凭证（服务端只签凭证，文件由前端直传 VOD）
        Route::any('/video/upload-auth', [CourseController::class, 'videoUploadAuth'])->name('adminCourseVideoUploadAuth');
        Route::any('/video/refresh-auth', [CourseController::class, 'videoRefreshAuth'])->name('adminCourseVideoRefreshAuth');

        // 课程包管理
        Route::any('/package/list', [CourseController::class, 'packageList'])->name('adminCoursePackageList');
        Route::any('/package/add', [CourseController::class, 'packageAdd'])->name('adminCoursePackageAdd');
        Route::any('/package/save', [CourseController::class, 'packageSave'])->name('adminCoursePackageSave');
        Route::any('/package/set-courses', [CourseController::class, 'packageSetCourses'])->name('adminCoursePackageSetCourses');
        Route::any('/package/course-ids', [CourseController::class, 'packageCourseIds'])->name('adminCoursePackageCourseIds');
        Route::any('/package/delete', [CourseController::class, 'packageDelete'])->name('adminCoursePackageDelete');

        // 评论审核
        Route::any('/comment/list', [CourseController::class, 'commentList'])->name('adminCourseCommentList');
        Route::any('/comment/pass', [CourseController::class, 'commentPass'])->name('adminCourseCommentPass');
        Route::any('/comment/reject', [CourseController::class, 'commentReject'])->name('adminCourseCommentReject');
        Route::any('/comment/delete', [CourseController::class, 'commentDelete'])->name('adminCourseCommentDelete');

        // 敏感词
        Route::any('/word/list', [CourseController::class, 'wordList'])->name('adminCourseWordList');
        Route::any('/word/add', [CourseController::class, 'wordAdd'])->name('adminCourseWordAdd');
        Route::any('/word/save', [CourseController::class, 'wordSave'])->name('adminCourseWordSave');
        Route::any('/word/modify', [CourseController::class, 'wordModify'])->name('adminCourseWordAttr');
        Route::any('/word/delete', [CourseController::class, 'wordDelete'])->name('adminCourseWordDelete');

        // 订单
        Route::any('/order/list', [CourseController::class, 'orderList'])->name('adminCourseOrderList');
        Route::any('/order/detail', [CourseController::class, 'orderDetail'])->name('adminCourseOrderDetail');
        Route::any('/order/export', [CourseController::class, 'orderExport'])->name('adminCourseOrderExport');

        // 统计
        Route::any('/stats', [CourseController::class, 'stats'])->name('adminCourseStats'); // 汇总指标
        Route::any('/stats/trend', [CourseController::class, 'statsTrend'])->name('adminCourseStatsTrend'); // 趋势（近7/30/90天）

        // 拖拽排序
        Route::post('/chapter/sort', [CourseController::class, 'chapterSort'])->name('adminCourseChapterSort');
        Route::post('/video/sort', [CourseController::class, 'videoSort'])->name('adminCourseVideoSort');

        // 课程下拉选项（章节视频页 / VOD选片页）
        Route::any('/options', [CourseController::class, 'options'])->name('adminCourseOptions');

        // 独立页面（P3：分类/课程包/敏感词/章节视频/统计/VOD选片）
        Route::get('/category-page', [CourseController::class, 'categoryPage'])->name('adminCourseCategoryPage');
        Route::get('/package-page', [CourseController::class, 'packagePage'])->name('adminCoursePackagePage');
        Route::get('/word-page', [CourseController::class, 'wordPage'])->name('adminCourseWordPage');
        Route::get('/chapter-page', [CourseController::class, 'chapterPage'])->name('adminCourseChapterPage');
        Route::get('/stats-page', [CourseController::class, 'statsPage'])->name('adminCourseStatsPage');
        Route::get('/vod-page', [CourseController::class, 'vodPage'])->name('adminCourseVodPage');
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
