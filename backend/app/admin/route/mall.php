<?php

use app\admin\controller\mall\ActivityController;
use app\admin\controller\mall\BrandController;
use app\admin\controller\mall\CategoryController;
use app\admin\controller\mall\CategoryHomeController;
use app\admin\controller\mall\ExpressController;
use app\admin\controller\mall\goods\GoodsModelController;
use app\admin\controller\mall\goods\GoodsSkuController;
use app\admin\controller\mall\goods\GoodsSpecController;
use app\admin\controller\mall\goods\GoodsSpecValueController;
use app\admin\controller\mall\GoodsController;
use app\admin\controller\mall\OrderController;
use app\admin\controller\mall\PostageChildController;
use app\admin\controller\mall\PostageController;
use app\admin\controller\mall\ReturnController;
use app\admin\controller\mall\ReturnAddressController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::group('/mall', function () {
        // 品牌
        Route::group('/brand', function () {
            Route::any('', [BrandController::class, 'index'])->name('adminBrandList'); // 品牌列表
            Route::any('/add', [BrandController::class, 'add'])->name('adminBrandAdd'); // 添加
            Route::any('/edit', [BrandController::class, 'edit'])->name('adminBrandEdit'); // 编辑
            Route::any('/save', [BrandController::class, 'save'])->name('adminBrandSave'); // 保存
            Route::any('/delete', [BrandController::class, 'delete'])->name('adminBrandDelete'); // 删除
            Route::any('/modify', [BrandController::class, 'modify'])->name('adminBrandAttribute'); // 属性修改
            Route::get('/json', [BrandController::class, 'getJsonList'])->name('adminBrandJsonList'); // 品牌json列表
        });
        // 分类
        Route::group('/category', function () {
            Route::any('', [CategoryController::class, 'index'])->name('adminCategoryList'); // 分类列表
            Route::any('/add', [CategoryController::class, 'add'])->name('adminCategoryAdd'); // 添加
            Route::any('/edit', [CategoryController::class, 'edit'])->name('adminCategoryEdit'); // 编辑
            Route::any('/save', [CategoryController::class, 'save'])->name('adminCategorySave'); // 保存
            Route::any('/delete', [CategoryController::class, 'delete'])->name('adminCategoryDelete'); // 删除
            Route::any('/modify', [CategoryController::class, 'modify'])->name('adminCategoryAttribute'); // 属性修改
            Route::get('/json', [CategoryController::class, 'getJsonList'])->name('adminCategoryJsonList'); // 分类json列表
            Route::group('/home', function () {
                Route::get('', [CategoryHomeController::class, 'index'])->name('adminCategoryHomeList'); // 首页分类列表
                Route::any('/add', [CategoryHomeController::class, 'add'])->name('adminCategoryHomeAdd'); // 添加
                Route::any('/edit', [CategoryHomeController::class, 'edit'])->name('adminCategoryHomeEdit'); // 编辑
                Route::any('/save', [CategoryHomeController::class, 'save'])->name('adminCategoryHomeSave'); // 保存
                Route::any('/modify', [CategoryHomeController::class, 'modify'])->name('adminCategoryHomeAttribute'); // 属性修改
                Route::any('/delete', [CategoryHomeController::class, 'delete'])->name('adminCategoryHomeDelete'); // 删除
            });
        });
        // 运费模板
        Route::group('/postage', function () {
            Route::any('', [PostageController::class, 'index'])->name('adminPostageList'); // 运费模板列表
            Route::any('/add', [PostageController::class, 'add'])->name('adminPostageAdd'); // 添加
            Route::any('/edit', [PostageController::class, 'edit'])->name('adminPostageEdit'); // 编辑
            Route::any('/save', [PostageController::class, 'save'])->name('adminPostageSave'); // 保存
            Route::any('/delete', [PostageController::class, 'delete'])->name('adminPostageDelete'); // 删除
            Route::any('/modify', [PostageController::class, 'modify'])->name('adminPostageAttribute'); // 属性修改
            Route::any('/ship', [PostageController::class, 'ship'])->name('adminPostageShip'); // 不发货地区
            Route::any('/area', [PostageController::class, 'getAreaJson'])->name('adminPostageAreaJson'); // 不发货地区
            Route::get('/area/name', [PostageController::class, 'getAreaName'])->name('adminPostageAreaName'); // 不发货地区
        });
        // 运费子模板
        Route::group('/postage/child', function () {
            Route::any('', [PostageChildController::class, 'index'])->name('adminPostageChild'); // 运费模板列表
            Route::any('/add', [PostageChildController::class, 'add'])->name('adminPostageAddChild'); // 添加
            Route::any('/edit', [PostageChildController::class, 'edit'])->name('adminPostageEditChild'); // 编辑
            Route::any('/save', [PostageChildController::class, 'save'])->name('adminPostageSaveChild'); // 保存
            Route::any('/delete', [PostageChildController::class, 'delete'])->name('adminPostageDeleteChild'); // 删除
            Route::any('/modify', [PostageChildController::class, 'modify'])->name('adminPostageAttributeChild'); // 属性修改
            Route::any('/fee', [PostageChildController::class, 'feeArea'])->name('adminPostageChildFee'); // 邮费地区编码地区
        });
        // 快递公司
        Route::group('/express', function () {
            Route::any('', [ExpressController::class, 'index'])->name('adminExpressList'); // 快递公司列表
            Route::any('/add', [ExpressController::class, 'add'])->name('adminExpressAdd'); // 添加
            Route::any('/edit', [ExpressController::class, 'edit'])->name('adminExpressEdit'); // 编辑
            Route::any('/save', [ExpressController::class, 'save'])->name('adminExpressSave'); // 保存
            Route::any('/delete', [ExpressController::class, 'delete'])->name('adminExpressDelete'); // 删除
        });
        // 商品
        Route::group('/goods', function () {
            Route::any('', [GoodsController::class, 'index'])->name('adminGoodsList'); // 商品列表
            Route::any('/add', [GoodsController::class, 'add'])->name('adminGoodsAdd'); // 添加
            Route::any('/edit', [GoodsController::class, 'edit'])->name('adminGoodsEdit'); // 编辑
            Route::any('/save', [GoodsController::class, 'save'])->name('adminGoodsSave'); // 保存
            Route::any('/delete', [GoodsController::class, 'delete'])->name('adminGoodsDelete'); // 删除
            Route::any('/attribute', [GoodsController::class, 'modify'])->name('adminGoodsAttribute'); // 属性修改
            Route::post('/addVirtualSale', [GoodsController::class, 'addVirtualSale'])->name('adminGoodsAddVirtualSale'); // 批量添加虚拟销量
            Route::get('/combo', [GoodsController::class, 'combo'])->name('adminGoodsCombo'); // 礼包组合配置回显
            Route::get('/searchJson', [GoodsController::class, 'searchJson'])->name('adminGoodsSearchJson'); // 礼包子项商品搜索（选择弹窗）
            Route::post('/saveCombo', [GoodsController::class, 'saveCombo'])->name('adminGoodsSaveCombo'); // 礼包组合维护保存
            Route::post('/convertCombo', [GoodsController::class, 'convertCombo'])->name('adminGoodsConvertCombo'); // 已上架商品转为组合礼包

            // 商品sku
            Route::group('/sku', function () {
                Route::any('/goodsSkuList', [GoodsSkuController::class, 'getGoodsSkuList'])->name('adminGoodsSkuList'); // 商品sku列表
            });
            // 商品模型
            Route::group('/model', function () {
                Route::any('', [GoodsModelController::class, 'index'])->name('adminGoodsModelList'); // 商品模型列表
                Route::any('/add', [GoodsModelController::class, 'add'])->name('adminGoodsModelAdd'); // 添加
                Route::any('/edit', [GoodsModelController::class, 'edit'])->name('adminGoodsModelEdit'); // 编辑
                Route::any('/save', [GoodsModelController::class, 'save'])->name('adminGoodsModelSave'); // 保存
                Route::any('/delete', [GoodsModelController::class, 'delete'])->name('adminGoodsModelDelete'); // 删除
                Route::get('/json', [GoodsModelController::class, 'getJsonList'])->name('adminGoodsModelJsonList'); // 模型json列表
                Route::get('/getSpecAttrData', [GoodsModelController::class, 'getSpecAttrData'])->name('adminGoodsModelSpecAttrData'); // 模型规格属性列表
            });
            // 商品规格
            Route::group('/spec', function () {
                Route::any('/add', [GoodsSpecController::class, 'add'])->name('adminGoodsSpecAdd'); // 添加
                Route::any('/delete', [GoodsSpecController::class, 'delete'])->name('adminGoodsSpecDelete'); // 添加
                Route::any('/json', [GoodsSpecController::class, 'index'])->name('adminGoodsSpecJsonList'); // 规格json列表
            });
            // 商品规格值
            Route::group('/spec_value', function () {
                Route::any('/add', [GoodsSpecValueController::class, 'add'])->name('adminGoodsSpecValueAdd'); // 添加
                Route::any('/delete', [GoodsSpecValueController::class, 'delete'])->name('adminGoodsSpecValueDelete'); // 删除
                Route::any('/json', [GoodsSpecValueController::class, 'index'])->name('adminGoodsSpecValueJsonList'); // 规格值json列表
            });
        });
        // 订单
        Route::group('/order', function () {
            Route::get('', [OrderController::class, 'index'])->name('adminOrderList'); // 订单列表
            Route::get('/info', [OrderController::class, 'info'])->name('adminOrderInfo'); // 订单详情
            Route::post('/cancel', [OrderController::class, 'cancel'])->name('adminOrderCancel'); // 取消订单
            Route::post('/sync_express', [OrderController::class, 'sync_express'])->name('adminSyncExpress'); // 同步物流
            Route::post('/sync_virtual', [OrderController::class, 'sync_virtual'])->name('adminOrderSyncVirtual'); // 订单一键同步（补子明细+补发兑换码，幂等）
            Route::any('/batch/ship', [OrderController::class, 'batch_ship'])->name('adminBatchShipGoods'); //批量发货
            Route::post('/batch-ship-orders', [OrderController::class, 'batch_ship_orders'])->name('adminOrderBatchShipOrders'); //按勾选订单批量发货
            Route::post('/ship', [OrderController::class, 'ship_goods'])->name('adminShipGoods'); //发货
            Route::post('/self-pickup-ship', [OrderController::class, 'self_pickup_ship'])->name('adminOrderSelfPickupShip'); //自提发货（单商品行，无需物流）
            Route::get('/mall/area', [OrderController::class, 'getMallArea'])->name('adminOrderMallArea'); // 获取专区名称
            Route::post('/export/ship', [OrderController::class, 'exportShipOrderList'])->name('adminOrderExportShip'); //发货
            Route::post('/use', [OrderController::class, 'used_order'])->name('adminOrderUsed'); //订单使用
            Route::get('/payList', [OrderController::class, 'pay_orders'])->name('adminPayOrderList'); // 支付对应订单列表
            Route::post('/edit-address', [OrderController::class, 'editAddress'])->name('adminOrderEditAddress'); // 修改收货地址
        });
        
        // 退货管理
        Route::group('/return', function () {
            Route::get('', [ReturnController::class, 'index'])->name('adminReturnList'); // 退货申请列表
            Route::get('/info', [ReturnController::class, 'info'])->name('adminReturnInfo'); // 退货申请详情
            Route::post('/pass', [ReturnController::class, 'pass'])->name('adminReturnPass'); // 审核通过
            Route::post('/reject', [ReturnController::class, 'reject'])->name('adminReturnReject'); // 审核拒绝
            Route::post('/confirm', [ReturnController::class, 'confirmReceipt'])->name('submitConfirmReceipt'); // 确认收货
            Route::post('/refund', [ReturnController::class, 'refund'])->name('adminReturnRefund'); // 发起退款
            Route::post('/refundComplete', [ReturnController::class, 'refundComplete'])->name('adminReturnRefundComplete'); // 退款完成
            Route::get('/verifyRefund', [ReturnController::class, 'verifyRefund'])->name('adminReturnVerifyRefund'); // 主动查询微信退款状态
            Route::post('/saveReturnAddress', [ReturnController::class, 'saveReturnAddress'])->name('adminReturnSaveReturnAddress'); // 保存退货地址并审核
        });

        // 退货地址管理
        Route::group('/return_address', function () {
            Route::get('', [ReturnAddressController::class, 'index'])->name('adminReturnAddressList'); // 退货地址列表
            Route::any('/add', [ReturnAddressController::class, 'add'])->name('adminReturnAddressAdd'); // 添加退货地址
            //Route::post('/add', [ReturnAddressController::class, 'add'])->name('adminReturnAddressAddPost'); // 添加退货地址提交
            Route::any('/edit', [ReturnAddressController::class, 'edit'])->name('adminReturnAddressEdit'); // 编辑退货地址
            //Route::post('/edit', [ReturnAddressController::class, 'edit'])->name('adminReturnAddressEditPost'); // 编辑退货地址提交
            Route::post('/delete', [ReturnAddressController::class, 'delete'])->name('adminReturnAddressDelete'); // 删除退货地址
            Route::post('/setDefault', [ReturnAddressController::class, 'setDefault'])->name('adminReturnAddressSetDefault'); // 设置默认退货地址
        });
        
        // 商城活动
        Route::group('/activity', function () {
            Route::any('', [ActivityController::class, 'index'])->name('adminActivityIndex'); // 活动列表
            Route::any('/add', [ActivityController::class, 'add'])->name('adminActivityAdd'); // 新增
            Route::any('/edit', [ActivityController::class, 'edit'])->name('adminActivityEdit'); // 编辑
            Route::any('/save', [ActivityController::class, 'save'])->name('adminActivitySave'); // 保存
            Route::any('/delete', [ActivityController::class, 'delete'])->name('adminActivityDelete'); // 删除
            Route::any('/modify', [ActivityController::class, 'modify'])->name('adminActivityAttribute'); // 属性修改
            Route::any('/goods', [ActivityController::class, 'goods'])->name('adminActivityGoods'); // 商品配置
            Route::any('/goodsJson', [ActivityController::class, 'goodsJson'])->name('adminActivityGoodsJson'); // 商品礼包JSON
            Route::any('/goodsSave', [ActivityController::class, 'goodsSave'])->name('adminActivityGoodsSave'); // 商品配置保存
            Route::any('/goodsDelete', [ActivityController::class, 'goodsDelete'])->name('adminActivityGoodsDelete'); // 商品配置删除
            Route::any('/grantLog', [ActivityController::class, 'grantLog'])->name('adminActivityGrantLog'); // 发放记录
            Route::any('/grantRetry', [ActivityController::class, 'grantRetry'])->name('adminActivityGrantRetry'); // 重新发放
            Route::any('/learnGrantLog', [ActivityController::class, 'learnGrantLog'])->name('adminActivityLearnGrantLog'); // 学习送积分记录
            Route::any('/learnGrantRetry', [ActivityController::class, 'learnGrantRetry'])->name('adminActivityLearnGrantRetry'); // 学习送积分重新发放
            Route::any('/statistics', [ActivityController::class, 'statistics'])->name('adminActivityStatistics'); // 数据统计
        });
    });

})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);