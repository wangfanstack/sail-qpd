<?php

use app\admin\controller\IndexController;
use app\admin\controller\system\AdminController;
use app\admin\controller\system\AdminLogController;
use app\admin\controller\system\CoinController;
use app\admin\controller\system\ConfigArrayController;
use app\admin\controller\system\ConfigTransferController;
use app\admin\controller\system\ConfigWithdrawController;
use app\admin\controller\system\MenusController;
use app\admin\controller\system\ParamsController;
use app\admin\controller\system\ParamsGroupController;
use app\admin\controller\system\RateController;
use app\admin\controller\system\RoleController;
use app\admin\controller\system\SettingController;
use app\admin\controller\system\SettlementController;
use app\admin\controller\system\WaterTypeController;
use Webman\Route;

$app = '/' . config('admin.app_alias', 'admin');

Route::group($app, function () {
    Route::any('', [IndexController::class, 'index'])->name('index'); // 首页路由
    Route::any('/console', [IndexController::class, 'console'])->name('console'); // 首页控制台
    Route::any('/consoleData', [IndexController::class, 'consoleData'])->name('consoleData'); // 综合统计仪表板数据接口
    Route::any('/clean', [IndexController::class, 'clean'])->name('adminClean'); // 清除缓存

    // 系统配置
    Route::group('/setting', function () {
        // 设置
        Route::any('', [SettingController::class, 'config'])->name('adminSetting');
        Route::any('/sanfang', [SettingController::class, 'config'])->name('adminSettingSanfang')->setParams(['type' => 1]);
        Route::any('/payment', [SettingController::class, 'config'])->name('adminSettingPayment')->setParams(['type' => 2]);
        Route::post('/save', [SettingController::class, 'save'])->name('adminSettingSave');

        // 汇率
        Route::group('/rate', function () {
            Route::any('', [RateController::class, 'index'])->name('adminRateList');// 列表
            Route::any('/add', [RateController::class, 'add'])->name('adminRateAdd'); // 添加
            Route::any('/edit', [RateController::class, 'edit'])->name('adminRateEdit'); // 编辑
            Route::any('/save', [RateController::class, 'save'])->name('adminRateSave'); // 保存
            Route::any('/delete', [RateController::class, 'delete'])->name('adminRateDelete'); // 删除
            Route::any('/modify', [RateController::class, 'modify'])->name('adminRateAttribute'); // 属性修改
        });
    });

    Route::group('/system', function () {
        // 菜单
        Route::group('/menu', function () {
            Route::any('', [MenusController::class, 'index'])->name('adminSystemMenus');// 列表
            Route::any('/add', [MenusController::class, 'add'])->name('adminSystemMenusAdd'); // 添加
            Route::any('/edit', [MenusController::class, 'edit'])->name('adminSystemMenusEdit'); // 编辑
            Route::any('/save', [MenusController::class, 'save'])->name('adminSystemMenusSave'); // 保存
            Route::any('/delete', [MenusController::class, 'delete'])->name('adminSystemMenusDelete'); // 删除
            Route::any('/modify', [MenusController::class, 'modify'])->name('adminSystemMenusAttribute'); // 属性修改
            Route::any('/refresh_cache', [MenusController::class, 'refreshCache'])->name('adminSystemMenusRefreshCache'); // 刷新缓存
            Route::get('/json', [MenusController::class, 'getJsonList'])->name('adminSystemJsonMenus');// json列表数据
        });
        // 配置分组
        Route::group('/params/group', function () {
            Route::any('', [ParamsGroupController::class, 'index'])->name('adminParamsGroupList');// 列表
            Route::any('/add', [ParamsGroupController::class, 'add'])->name('adminParamsGroupAdd'); // 添加
            Route::any('/edit', [ParamsGroupController::class, 'edit'])->name('adminParamsGroupEdit'); // 编辑
            Route::any('/save', [ParamsGroupController::class, 'save'])->name('adminParamsGroupSave'); // 保存
            Route::any('/delete', [ParamsGroupController::class, 'delete'])->name('adminParamsGroupDelete'); // 删除
            Route::any('/modify', [ParamsGroupController::class, 'modify'])->name('adminParamsGroupAttribute'); // 属性修改
        });
        // 配置列表
        Route::group('/params', function () {
            Route::any('', [ParamsController::class, 'index'])->name('adminParamsList');// 列表
            Route::any('/add', [ParamsController::class, 'add'])->name('adminParamsAdd'); // 添加
            Route::any('/edit', [ParamsController::class, 'edit'])->name('adminParamsEdit'); // 编辑
            Route::any('/save', [ParamsController::class, 'save'])->name('adminParamsSave'); // 保存
            Route::any('/delete', [ParamsController::class, 'delete'])->name('adminParamsDelete'); // 删除
            Route::any('/modify', [ParamsController::class, 'modify'])->name('adminParamsAttribute'); // 属性修改
        });
        // 系统币种
        Route::group('/coin', function () {
            Route::any('', [CoinController::class, 'index'])->name('adminCoinList');// 列表
            Route::any('/add', [CoinController::class, 'add'])->name('adminCoinAdd'); // 添加
            Route::any('/edit', [CoinController::class, 'edit'])->name('adminCoinEdit'); // 编辑
            Route::any('/save', [CoinController::class, 'save'])->name('adminCoinSave'); // 保存
            Route::any('/delete', [CoinController::class, 'delete'])->name('adminCoinDelete'); // 删除
            Route::any('/modify', [CoinController::class, 'modify'])->name('adminCoinAttribute'); // 属性修改
            Route::get('/json', [CoinController::class, 'getJsonList'])->name('adminCoinJsonList');// json列表
            Route::post('/sync', [CoinController::class, 'sync'])->name('adminCoinSync');// 同步账户
            Route::any('/extend', [CoinController::class, 'extend'])->name('adminCoinExtend');// 扩展功能
            Route::any('/extendDel', [CoinController::class, 'extendDel'])->name('adminCoinExtendDel');// 扩展功能删除
        });

        // 系统流水类型
        Route::group('/waterType', function () {
            Route::any('', [WaterTypeController::class, 'index'])->name('adminWaterTypeList');// 列表
            Route::any('/add', [WaterTypeController::class, 'add'])->name('adminWaterTypeAdd'); // 添加
            Route::any('/edit', [WaterTypeController::class, 'edit'])->name('adminWaterTypeEdit'); // 编辑
            Route::any('/save', [WaterTypeController::class, 'save'])->name('adminWaterTypeSave'); // 保存
            Route::any('/delete', [WaterTypeController::class, 'delete'])->name('adminWaterTypeDelete'); // 删除
            Route::any('/json', [WaterTypeController::class, 'indexJson'])->name('adminWaterTypeJsonList');// JSON列表
        });

        //结算任务管理
        Route::group('/settle', function () {
            Route::any('', [SettlementController::class, 'index'])->name('adminSettleList');// 列表
            Route::any('/add', [SettlementController::class, 'add'])->name('adminSettleAdd'); // 添加
            Route::any('/edit', [SettlementController::class, 'edit'])->name('adminSettleEdit'); // 编辑
            Route::any('/save', [SettlementController::class, 'save'])->name('adminSettleSave'); // 保存
            Route::any('/delete', [SettlementController::class, 'delete'])->name('adminSettleDelete'); // 删除
        });

        //管理员
        Route::group('/admin', function () {
            Route::any('', [AdminController::class, 'index'])->name('adminList');// 列表
            Route::any('/add', [AdminController::class, 'add'])->name('adminAdd'); // 添加
            Route::any('/edit', [AdminController::class, 'edit'])->name('adminEdit'); // 编辑
            Route::any('/save', [AdminController::class, 'save'])->name('adminSave'); // 保存
            Route::any('/modify', [AdminController::class, 'modify'])->name('adminAttribute'); // 属性修改
            Route::any('/delete', [AdminController::class, 'delete'])->name('adminDelete'); // 删除
            Route::any('/info', [AdminController::class, 'info'])->name('adminInfo'); // 个人资料
        });

        // 角色
        Route::group('/role', function () {
            Route::any('', [RoleController::class, 'index'])->name('adminRoleList');// 列表
            Route::any('/add', [RoleController::class, 'add'])->name('adminRoleAdd'); // 添加
            Route::any('/edit', [RoleController::class, 'edit'])->name('adminRoleEdit'); // 编辑
            Route::any('/save', [RoleController::class, 'save'])->name('adminRoleSave'); // 保存
            Route::any('/delete', [RoleController::class, 'delete'])->name('adminRoleDelete'); // 删除
            Route::any('/modify', [RoleController::class, 'modify'])->name('adminRoleAttribute'); // 属性修改
            Route::get('/json', [RoleController::class, 'getJsonList'])->name('adminRoleJsonList');// json列表
        });

        // 操作日志
        Route::group('/log', function () {
            Route::any('', [AdminLogController::class, 'index'])->name('adminLogList');// 列表
            Route::any('/detail', [AdminLogController::class, 'detail'])->name('adminLogDetail');// 详情（数据级权限）
            Route::any('/export', [AdminLogController::class, 'export'])->name('adminLogExport');// 导出（数据级权限）
        });

        //Config参数配制
        Route::group('/config', function () {
            //数组参数
            Route::group('/arr', function () {
                Route::any('', [ConfigArrayController::class, 'index'])->name('adminConfigArrayList');// 列表
                Route::any('/add', [ConfigArrayController::class, 'add'])->name('adminConfigArrayAdd'); // 添加
                Route::any('/edit', [ConfigArrayController::class, 'edit'])->name('adminConfigArrayEdit'); // 编辑
                Route::any('/save', [ConfigArrayController::class, 'save'])->name('adminConfigArraySave'); // 保存
                Route::any('/delete', [ConfigArrayController::class, 'delete'])->name('adminConfigArrayDelete'); // 删除
                Route::any('/modify',
                    [ConfigArrayController::class, 'modify'])->name('adminConfigArrayAttribute'); // 属性修改
            });
            //充值参数
            //内部转账参数
            Route::group('/trans', function () {
                Route::any('', [ConfigTransferController::class, 'index'])->name('adminConfigTransferList');// 列表
                Route::any('/edit', [ConfigTransferController::class, 'edit'])->name('adminConfigTransferEdit'); // 编辑
                Route::any('/save', [ConfigTransferController::class, 'save'])->name('adminConfigTransferSave'); // 保存
                Route::any('/modify', [ConfigTransferController::class, 'modify'])->name('adminConfigTransferAttribute'); //属性修改
            });
            //货币转换参数
            //提现参数
            Route::group('/with', function () {
                Route::any('', [ConfigWithdrawController::class, 'index'])->name('adminConfigWithdrawList');// 列表
                Route::any('/edit', [ConfigWithdrawController::class, 'edit'])->name('adminConfigWithdrawEdit'); // 编辑
                Route::any('/save', [ConfigWithdrawController::class, 'save'])->name('adminConfigWithdrawSave'); // 保存
                Route::any('/modify', [ConfigWithdrawController::class, 'modify'])->name('adminConfigWithdrawAttribute'); //属性修改
            });
        });
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);