<?php


use app\api\controller\mall\CartController;
use app\api\controller\mall\CategoryController;
use app\api\controller\mall\ExpressController;
use app\api\controller\mall\goods\CommentController;
use app\api\controller\mall\goods\GoodsHistoryController;
use app\api\controller\mall\goods\GoodsCollectController;
use app\api\controller\mall\GoodsController;
use app\api\controller\mall\OrderController;
use app\api\controller\mall\ReturnController;
use app\api\controller\mall\VirtualCodeController;
use Webman\Route;

$app = '/api';

//授权接口
Route::group($app, function () {
    Route::group(function () {
        Route::group('/mall', function () {
            //购物车
            Route::group('/cart', function () {
                Route::get('', [CartController::class, 'list']); //列表
                Route::post('/add', [CartController::class, 'add']); //添加编辑
                Route::post('/delete', [CartController::class, 'delete']); //删除
            });
            //订单
            Route::group('/order', function () {
                Route::get('/confirm', [OrderController::class, 'confirm']); //提交订单页面
                Route::post('/add', [OrderController::class, 'add']); //提交订单
                Route::get('/list', [OrderController::class, 'orderList']);//我的订单列表
                Route::get('/info', [OrderController::class, 'orderInfo']);//订单详情
                Route::get('/number', [OrderController::class, 'statisticsOrder']);//统计商城订单各个状态下的数量
                Route::get('/result', [OrderController::class, 'orderPayResult']);//查询支付订单状态
                Route::post('/cancel', [OrderController::class, 'orderCancel']);//取消订单（礼包已付订金订单取消时原路退回订金）
                Route::post('/take', [OrderController::class, 'orderTake']);//确认收货
                Route::post('/delete', [OrderController::class, 'orderDelete']);//删除订单
                Route::post('/edit_address', [OrderController::class, 'editAddress']);//修改收货地址（未发货前）
            });
            //退货
            Route::group('/return', function () {
                Route::get('/apply_page', [ReturnController::class, 'applyPage']); //退货申请页面
                Route::post('/apply', [ReturnController::class, 'apply']); //提交退货申请
                Route::get('/list', [ReturnController::class, 'list']); //退货申请列表
                Route::get('/info', [ReturnController::class, 'info']); //退货申请详情
                Route::post('/fill_express', [ReturnController::class, 'fillExpress']); //填写退货物流信息
            });
            //虚拟商品兑换码
            Route::group('/virtual-code', function () {
                Route::post('/redeem', [VirtualCodeController::class, 'redeem']); //兑换码核销
                Route::get('/list', [VirtualCodeController::class, 'list']); //我的兑换码列表
            });
            //物流
            Route::group('/express', function () {
                Route::get('/list', [ExpressController::class, 'getExpressInfo']);//获取商品物流信息
                Route::post('/submit', [ExpressController::class, 'submitExpressInfo']);//提交物流信息
            });
            Route::group('/goods', function () {
                Route::get('/history', [GoodsHistoryController::class, 'goodsHistoryList']);//商品访问记录
                Route::group('/collect', function () {
                    Route::post('', [GoodsCollectController::class, 'goodsCollect']); //收藏
                    Route::get('/list', [GoodsCollectController::class, 'goodsCollectList']); //收藏列表
                });
                //评论
                Route::group('/comment', function () {
                    Route::get('/page', [CommentController::class, 'page']); //评论页面
                    Route::post('/add', [CommentController::class, 'add']); //添加评论
                });
            });
        });
    });
})->middleware([
    \app\middleware\ApiTokenCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
//无需授权接口
Route::group($app, function () {
    Route::group('/mall', function () {
        Route::group('/category', function () {
            Route::get('', [CategoryController::class, 'categoryList']); // 商品分类
        });
        //商品列表
        Route::group('/goods', function () {
            Route::get('/list', [GoodsController::class, 'goodsList']);//商品列表
            Route::get('/info', [GoodsController::class, 'goodsInfo']);//商品详情
            //评论
            Route::group('/comment', function () {
                Route::get('/list', [CommentController::class, 'list']); //评论列表
            });
        });
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);
