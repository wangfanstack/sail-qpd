# QB1 B 商城商品与营销模块

> 阶段 2 / T2-01、T2-04；执行者：backend-analyst；日期：2026-11-30；基准：22:17 工作区；证据为相对 E:\yudao-pro 的路径:行号

**阅读约定**

- 路径前缀均相对 `E:\yudao-pro`：`P/` = `yudao-module-mall/yudao-module-product/src/main/java/cn/sailstack/module/product/`；`M/` = `yudao-module-mall/yudao-module-promotion/src/main/java/cn/sailstack/module/promotion/`；`S/` = `yudao-module-mall/yudao-module-statistics/src/main/java/cn/sailstack/module/statistics/`；`T/` = `yudao-module-mall/yudao-module-trade/src/main/java/cn/sailstack/module/trade/`；`MEM/` = `yudao-module-member/src/main/java/cn/sailstack/module/member/`；`F/` = `yudao-framework/`。
- `B02` = `docs/migration/phase-02-target-analysis/B02-数据库完整结构.md`（仅按片段读取）；`B09` = 同目录 `B09-实际数据抽样分析.md`（仅检索个别行）；`YAML` = `yudao-server/src/main/resources/application.yaml`（仅读取租户与 MyBatis-Plus 两段非敏感配置）。
- `DDL-p` / `DDL-m` / `DDL-s` = `script/sql/mall/` 下 `2026_11_27-mall-product` / `-promotion` / `-statistics` 三个 `create_table.sql`；`TD` / `TDC` = 同目录 `2026_11_27-mall-test_data.sql` / `2026_11_27-mall-test_data_clean.sql`。
- 本文只读：未连接数据库、未运行构建、未修改任何文件（本文件除外）。「未确认」= 仓库源码无法证明；「推断」= 由多项证据推出、未经数据核对。

## 0. 结论速览

1. **租户**：本范围 17 张表的 DO 都只继承 `BaseDO`（无 `tenantId` 字段），但表有 `tenant_id NOT NULL DEFAULT 0`；租户开启且忽略表清单为空，MyBatis-Plus 租户拦截器会自动约束这些表。原生 SQL 导入若漏写 `tenant_id`，数据落入租户 0，对业务租户不可见（见 4.1）。
2. **主键与时间**：目标库为 MySQL → 自增主键。走现有 Service 新增会丢失创建时间、上下架状态、销量、浏览量（见 4.1、5.1）。
3. **唯一性**：除主键外没有唯一索引，模块内也没有任何 `DuplicateKeyException` 处理。品牌名、属性名、(属性, 属性值)、(用户, SPU) 收藏、(用户, 订单项) 评价、(日期, SPU) 统计等处由代码假定唯一 → 去重必须由导入程序完成（见 4.2）。
4. **落库格式**：`slider_pic_urls`、`properties`、`sku_properties`、`pic_urls` 是 JSON；`delivery_types`、`product_scope_values`、`preview_pic_urls` 是**逗号分隔**而非 JSON（见 2）。
5. **目标库现状**：B09 已证实目标库现有数据全部是 2026-11-27 由脚本写入的测试数据、全部在租户 1（`B09:11,15`）；本文按 B02 行数与 `TDC` 固定 ID 区段独立核对一致。迁移前需决定这批数据的去留（见 6.2）。
6. **B02 阅读注意**：其索引表的「唯一」列对普通二级索引显示「是」，判断实为「非唯一」标志（见 4.1 末）。

## 1. 模块与调用链

### 1.1 模块依赖（pom）

| 模块 | 依赖要点 | 证据 |
| --- | --- | --- |
| yudao-server | member、pay、product、promotion、trade、statistics、ai1-springai、im 均为生效依赖（「默认注释」字样只是单行说明，依赖本身未被注释掉） | `yudao-server/pom.xml:38,44,51,56,61,66,72,79` |
| product | member（评价用 `MemberUserApi`）、trade-api（`DeliveryTypeEnum`）、web / security / mybatis / excel starter | `yudao-module-mall/yudao-module-product/pom.xml:23,30,39,43,49,61` |
| promotion | product、trade-api、system、infra、member、biz-tenant | `yudao-module-mall/yudao-module-promotion/pom.xml:24,29,34,39,44,51` |
| statistics | promotion、product、trade-api、member、pay、biz-tenant | `yudao-module-mall/yudao-module-statistics/pom.xml:23,28,33,38,43,50` |
| 聚合 | 根 pom 聚合 `yudao-module-mall`，其下含 product / promotion / trade / statistics / trade-api | `pom.xml:20`；`yudao-module-mall/pom.xml:21-24,32` |

- 依赖方向：statistics → promotion → product → member。promotion 经 `ProductSpuApi` / `ProductCategoryApi` 访问商品（`M/service/coupon/CouponTemplateServiceImpl.java:125,127`），符合「跨模块走 api 包」。
- 文档偏差：`AGENTS.md` §2 称 mall 各模块「参与构建，未引入」`yudao-server`，与 `yudao-server/pom.xml` 不符，以 pom 为准。
- 与迁移无关的营销子域（一句话）：秒杀 / 拼团 / 砍价 / 满减返利 / 积分商城是进行中活动的配置与记录，只通过 SPU / SKU ID 引用商品；客服（kefu）是即时会话消息。二者都不是历史主数据迁移对象，本文不展开。

### 1.2 调用链（Controller → Service → DO → Mapper → 表）

URL 前缀由包名自动映射：后台 `/admin-api`、用户端 `/app-api`。后台写接口均带 `@PreAuthorize("@ss.hasPermission('…')")`（如 `P/controller/admin/spu/ProductSpuController.java:48`）；商品详情等查询接口为 `@PermitAll`（`P/controller/app/spu/AppProductSpuController.java:85`），收藏 / 浏览记录依赖登录用户、无 `@PermitAll`。

| 实体 | 跳 | 类名 / 方法 | 路径:行号 |
| --- | --- | --- | --- |
| SPU | 入口·后台 | `ProductSpuController`（`/product/spu`） | `P/controller/admin/spu/ProductSpuController.java:37`；create :46-51、update :53-59、update-status :61-67、delete :69-76、get-detail :78-91、list-all-simple :93-101、list :103-110、page :112-118、get-count :120-125、export-excel :127-138 |
| SPU | 入口·用户端 | `AppProductSpuController` | `P/controller/app/spu/AppProductSpuController.java:40`；list-by-ids :51-65、page :67-80、get-detail :82-108（:99 浏览量 +1，:101 写浏览记录） |
| SPU | Service | `ProductSpuServiceImpl` | `P/service/spu/ProductSpuServiceImpl.java:43`；createSpu :56-75、updateSpu :77-95、updateSpuStatus :246-256、deleteSpu :160-177、getSpu :187-198、getSpuList :200-208、getSpuPage :215-238、updateSpuStock :240-244、updateBrowseCount :155-158 |
| SPU | DO → Mapper → 表 | `ProductSpuDO` → `ProductSpuMapper` → `product_spu` | `P/dal/dataobject/spu/ProductSpuDO.java:23`；`P/dal/mysql/spu/ProductSpuMapper.java:21`；selectPage(后台) :40-50、selectPage(用户端) :69-93、updateStock :101-117、updateBrowseCount :172-177 |
| SPU | 跨模块 API | `ProductSpuApi` / `ProductSpuApiImpl` | `P/api/spu/ProductSpuApi.java:33,47`；`P/api/spu/ProductSpuApiImpl.java:28,34,40` |
| SKU | 入口 | 无独立 CRUD 控制器：随 SPU 新增 / 编辑；库存变更来自 trade | `P/controller/admin/spu/ProductSpuController.java:46-59`；`T/service/order/handler/TradeProductSkuOrderHandler.java:26-44` |
| SKU | Service | `ProductSkuServiceImpl` | `P/service/sku/ProductSkuServiceImpl.java:38`；validateSkuList :87-144、createSkuList :146-150、updateSkuList :219-254、deleteSkuBySpuId :165-168、updateSkuStock :256-277、updateSkuProperty :170-192、updateSkuPropertyValue :194-217 |
| SKU | DO → Mapper → 表 | `ProductSkuDO` → `ProductSkuMapper` → `product_sku` | `P/dal/dataobject/sku/ProductSkuDO.java:21`；`P/dal/mysql/sku/ProductSkuMapper.java:15`；selectListBySpuId :27-33、updateStockIncr :45-52、updateStockDecr :61-70 |
| SKU | 跨模块 API | `ProductSkuApi` / `ProductSkuApiImpl` | `P/api/sku/ProductSkuApiImpl.java:46-49` |
| 类目 | 入口·后台 | `ProductCategoryController`（`/product/category`） | `P/controller/admin/category/ProductCategoryController.java:26`；create :33-38、update :40-45、delete :48-54、get :57-63、list :66-71 |
| 类目 | 入口·用户端 | `AppCategoryController` | `P/controller/app/category/AppCategoryController.java:28`；list :35-40、list-by-ids :44-53 |
| 类目 | Service | `ProductCategoryServiceImpl` | `P/service/category/ProductCategoryServiceImpl.java:34`；createCategory :42-52、updateCategory :54-68、deleteCategory :70-85、validateParentProductCategory :87-101、validateCategory :141-150、getCategoryLevel :152-171 |
| 类目 | DO → Mapper → 表 | `ProductCategoryDO` → `ProductCategoryMapper` → `product_category` | `P/dal/dataobject/category/ProductCategoryDO.java:15`；`P/dal/mysql/category/ProductCategoryMapper.java:18`；selectCountByParentId :29-31 |
| 类目 | 跨模块 API | `ProductCategoryApiImpl.validateCategoryList` | `P/api/category/ProductCategoryApiImpl.java:23` |
| 品牌 | 入口·后台 | `ProductBrandController`（`/product/brand`）；无用户端控制器 | `P/controller/admin/brand/ProductBrandController.java:26`；create :33-38、update :40-45、delete :48-54、get :57-63、list-all-simple :66-71、page :75-80、list :83-88 |
| 品牌 | Service | `ProductBrandServiceImpl` | `P/service/brand/ProductBrandServiceImpl.java:30`；createBrand :35-45、updateBrand :47-55、deleteBrand :57-63、validateBrandNameUnique :71-84、validateProductBrand :101-110 |
| 品牌 | DO → Mapper → 表 | `ProductBrandDO` → `ProductBrandMapper` → `product_brand` | `P/dal/dataobject/brand/ProductBrandDO.java:15`；`P/dal/mysql/brand/ProductBrandMapper.java:14`；selectByName :30-32 |
| 属性名 | 入口·后台 | `ProductPropertyController`（`/product/property`） | `P/controller/admin/property/ProductPropertyController.java:27`；create :34-39、update :41-46、delete :49-55、get :58-64、page :67-72、simple-list :75-79 |
| 属性名 | Service | `ProductPropertyServiceImpl` | `P/service/property/ProductPropertyServiceImpl.java:30`；createProperty :42-56、updateProperty :58-74、deleteProperty :76-89 |
| 属性名 | DO → Mapper → 表 | `ProductPropertyDO` → `ProductPropertyMapper` → `product_property` | `P/dal/dataobject/property/ProductPropertyDO.java:14`；`P/dal/mysql/property/ProductPropertyMapper.java:11`；selectByName :20-22 |
| 属性值 | 入口·后台 | `ProductPropertyValueController`（`/product/property/value`） | `P/controller/admin/property/ProductPropertyValueController.java:28`；create :35-40、update :42-47、delete :50-56、get :59-65、page :68-73、simple-list :76-81 |
| 属性值 | Service | `ProductPropertyValueServiceImpl` | `P/service/property/ProductPropertyValueServiceImpl.java:29`；createPropertyValue :38-51、updatePropertyValue :53-68、deletePropertyValue :70-74 |
| 属性值 | DO → Mapper → 表 | `ProductPropertyValueDO` → `ProductPropertyValueMapper` → `product_property_value` | `P/dal/dataobject/property/ProductPropertyValueDO.java:15`；`P/dal/mysql/property/ProductPropertyValueMapper.java:14`；selectListByPropertyId :16-19、selectByName :21-25 |
| 评价 | 入口·后台 | `ProductCommentController`（`/product/comment`） | `P/controller/admin/comment/ProductCommentController.java:23`；page :30-36、get :38-45、update-visible :47-53、reply :55-60、create :63-69 |
| 评价 | 入口·用户端 | `AppProductCommentController` | `P/controller/app/comment/AppProductCommentController.java:25`；page :32-49 |
| 评价 | 入口·跨模块 | 订单评价：`TradeOrderUpdateServiceImpl.createOrderItemComment0` → `productCommentApi.createComment` | `T/service/order/TradeOrderUpdateServiceImpl.java:1089-1092`；`P/api/comment/ProductCommentApiImpl.java:23` |
| 评价 | Service | `ProductCommentServiceImpl` | `P/service/comment/ProductCommentServiceImpl.java:36`；createComment(VO) :51-61、createComment(DTO) :63-78、validateCommentExists :86-91、updateCommentVisible :109-117、replyComment :119-127 |
| 评价 | DO → Mapper → 表 | `ProductCommentDO` → `ProductCommentMapper` → `product_comment` | `P/dal/dataobject/comment/ProductCommentDO.java:21`；`P/dal/mysql/comment/ProductCommentMapper.java:13`；selectPage(用户端) :43-52、selectByUserIdAndOrderItemId :54-58 |
| 收藏 | 入口·用户端 | `AppFavoriteController`（`/product/favorite`） | `P/controller/app/favorite/AppFavoriteController.java:28`；create :36-40、delete :42-47、page :49-66、exits :68-73、get-count :75-79 |
| 收藏 | 入口·后台 | `ProductFavoriteController`（仅分页，只读） | `P/controller/admin/favorite/ProductFavoriteController.java:30,40-50` |
| 收藏 | Service | `ProductFavoriteServiceImpl` | `P/service/favorite/ProductFavoriteServiceImpl.java:26`；createFavorite :31-41、deleteFavorite :43-51、getFavorite :63-66、getFavoriteCount :68-71 |
| 收藏 | DO → Mapper → 表 | `ProductFavoriteDO` → `ProductFavoriteMapper` → `product_favorite` | `P/dal/dataobject/favorite/ProductFavoriteDO.java:15`；`P/dal/mysql/favorite/ProductFavoriteMapper.java:13`；selectByUserIdAndSpuId :15-18 |
| 浏览记录 | 入口·用户端 | `AppProductBrowseHistoryController`（`/product/browse-history`）；写入发生在商品详情接口 | `P/controller/app/history/AppProductBrowseHistoryController.java:32`；delete :40-45、clean :47-52、page :54-72；`P/controller/app/spu/AppProductSpuController.java:101` |
| 浏览记录 | 入口·后台 | `ProductBrowseHistoryController`（仅分页，只读） | `P/controller/admin/history/ProductBrowseHistoryController.java:31,40-56` |
| 浏览记录 | Service | `ProductBrowseHistoryServiceImpl` | `P/service/history/ProductBrowseHistoryServiceImpl.java:22`；createBrowseHistory :29-54、hideUserBrowseHistory :56-59 |
| 浏览记录 | DO → Mapper → 表 | `ProductBrowseHistoryDO` → `ProductBrowseHistoryMapper` → `product_browse_history` | `P/dal/dataobject/history/ProductBrowseHistoryDO.java:14`；`P/dal/mysql/history/ProductBrowseHistoryMapper.java:21`；selectByUserIdAndSpuId :23-26、updateUserDeletedByUserId :37-42、selectPageByUserIdOrderByCreateTimeAsc :44-49 |
| 商品统计 | 入口 | `ProductStatisticsController`（`/statistics/product`，只读）；写入只来自定时任务 | `S/controller/admin/product/ProductStatisticsController.java:38`；analyse :48、list :55、export-excel :63、rank-page :73 |
| 商品统计 | Job → Service | `ProductStatisticsJob`（`@TenantJob`，参数 = 统计天数）→ `ProductStatisticsServiceImpl.statisticsProduct` | `S/job/product/ProductStatisticsJob.java:30-45`；`S/service/product/ProductStatisticsServiceImpl.java:68-75,83-115` |
| 商品统计 | DO → Mapper → 表 | `ProductStatisticsDO` → `ProductStatisticsMapper`（+ XML）→ `product_statistics` | `S/dal/dataobject/product/ProductStatisticsDO.java:16`；`S/dal/mysql/product/ProductStatisticsMapper.java:26,74-80`；`yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/product/ProductStatisticsMapper.xml:5-104` |
| banner | 入口·后台 | `BannerController`（`/promotion/banner`） | `M/controller/admin/banner/BannerController.java:26`；create :33-38、update :40-45、delete :48-54、get :57-62、page :66-71 |
| banner | 入口·用户端 | `AppBannerController` | `M/controller/app/banner/AppBannerController.java:21`；list :29-36、add-browse-count :38-45 |
| banner | Service | `BannerServiceImpl` | `M/service/banner/BannerServiceImpl.java:26`；createBanner :31-38、updateBanner :40-47、deleteBanner :49-55、addBannerBrowseCount :73-79、getBannerListByPosition :81-85 |
| banner | DO → Mapper → 表 | `BannerDO` → `BannerMapper` → `promotion_banner` | `M/dal/dataobject/banner/BannerDO.java:15`；`M/dal/mysql/banner/BannerMapper.java:19`；updateBrowseCount :29-33、selectBannerListByPosition :35-37 |
| 文章 | 入口·后台 | `ArticleController`（`/promotion/article`） | `M/controller/admin/article/ArticleController.java:26`；create :33-38、update :40-45、delete :48-54、get :57-63、page :66-71 |
| 文章 | 入口·用户端 | `AppArticleController` | `M/controller/app/article/AppArticleController.java:30`；list :37-49、page :51-56、get :58-70、add-browse-count :72-79 |
| 文章 | Service | `ArticleServiceImpl` | `M/service/article/ArticleServiceImpl.java:30`；createArticle :38-49、updateArticle :51-61、deleteArticle :63-69、addArticleBrowseCount :115-121 |
| 文章 | DO → Mapper → 表 | `ArticleDO` → `ArticleMapper` → `promotion_article` | `M/dal/dataobject/article/ArticleDO.java:15`；`M/dal/mysql/article/ArticleMapper.java:20`；selectList :35-38、selectPage(用户端) :45-47、updateBrowseCount :50-54 |
| 文章分类 | 入口 | `ArticleCategoryController`（后台）；`AppArticleCategoryController`（用户端） | `M/controller/admin/article/ArticleCategoryController.java:26`；create :33-38、update :40-45、delete :48-54、list-all-simple :66-71、page :76-81；`M/controller/app/article/AppArticleCategoryController.java:24,31-35` |
| 文章分类 | Service → DO → Mapper → 表 | `ArticleCategoryServiceImpl` → `ArticleCategoryDO` → `ArticleCategoryMapper` → `promotion_article_category` | `M/service/article/ArticleCategoryServiceImpl.java:28`；create :37-44、update :46-53、delete :55-67；`M/dal/dataobject/article/ArticleCategoryDO.java:15`；`M/dal/mysql/article/ArticleCategoryMapper.java:18` |
| 优惠券模板 | 入口·后台 | `CouponTemplateController`（`/promotion/coupon-template`） | `M/controller/admin/coupon/CouponTemplateController.java:25`；create :32-37、update :39-44、update-status :47-52、delete :55-61、get :64-70、page :73-78、list :81-87 |
| 优惠券模板 | 入口·用户端 | `AppCouponTemplateController`（只读） | `M/controller/app/coupon/AppCouponTemplateController.java:37`；get :49、list :64、list-by-ids :91、page :106 |
| 优惠券模板 | Service | `CouponTemplateServiceImpl` | `M/service/coupon/CouponTemplateServiceImpl.java:33`；createCouponTemplate :53-66、updateCouponTemplate :68-87、updateCouponTemplateStatus :89-95、updateCouponTemplateTakeCount :141-147 |
| 优惠券模板 | DO → Mapper → 表 | `CouponTemplateDO` → `CouponTemplateMapper` → `promotion_coupon_template` | `M/dal/dataobject/coupon/CouponTemplateDO.java:27`；`M/dal/mysql/coupon/CouponTemplateMapper.java:26`；updateTakeCount :44-54、buildCanTakeQueryConsumer :71-82 |
| 优惠券 | 入口·后台 | `CouponController`（`/promotion/coupon`） | `M/controller/admin/coupon/CouponController.java:33`；delete :42-48、page :51-56、get :68-74、send :77-82 |
| 优惠券 | 入口·用户端 | `AppCouponController` | `M/controller/app/coupon/AppCouponController.java:31`；take :40-53、page :58-64、get :66-71、get-unused-count :74-77 |
| 优惠券 | 其它入口 | 过期 Job；注册赠券事件；`CouponApi`（trade 调用） | `M/job/coupon/CouponExpireJob.java:22-28`；`M/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-30`；`M/api/coupon/CouponApi.java:24-55` |
| 优惠券 | Service | `CouponServiceImpl` | `M/service/coupon/CouponServiceImpl.java:47`；useCoupon :58-77、returnUsedCoupon :79-102、deleteCoupon :104-123、takeCoupon :125-145、takeCouponsByAdmin :147-167、invalidateCoupon :191-216、takeCouponByRegister :218-246、expireCoupon :248-288 |
| 优惠券 | DO → Mapper → 表 | `CouponDO` → `CouponMapper` → `promotion_coupon` | `M/dal/dataobject/coupon/CouponDO.java:24`；`M/dal/mysql/coupon/CouponMapper.java:26`；delete :47-51、updateByIdAndStatus :53-56、selectListByStatusAndValidEndTimeLe :83-87 |
| DIY 页面 | 入口 | `DiyPageController`（后台）；`AppDiyPageController`（用户端 get） | `M/controller/admin/diy/DiyPageController.java:25`；create :32-37、update :39-44、delete :47-53、update-property :91-96；`M/controller/app/diy/AppDiyPageController.java:23,30-36` |
| DIY 页面 | Service → DO → Mapper → 表 | `DiyPageServiceImpl` → `DiyPageDO` → `DiyPageMapper` → `promotion_diy_page` | `M/service/diy/DiyPageServiceImpl.java:38-46,49-57,66-80,84-89,121-126`；`M/dal/dataobject/diy/DiyPageDO.java:18`；`M/dal/mysql/diy/DiyPageMapper.java:29,33` |

## 2. 数据对象与表

通用说明（适用于本节 17 张表）：

- DO 只含业务字段 + `BaseDO` 的 5 个审计字段（`createTime` / `updateTime` / `creator` / `updater` / `deleted`，`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/dataobject/BaseDO.java:29-54`）；表比 DO 多一列 `tenant_id`（`bigint NOT NULL DEFAULT 0`）。
- 列表类字段的落库格式分两种：标注 `JacksonTypeHandler` 的为 JSON 数组文本；标注 `LongListTypeHandler` / `IntegerListTypeHandler` / `StringListTypeHandler` 的为**逗号分隔**（`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/type/LongListTypeHandler.java:24-29`、`IntegerListTypeHandler.java:24-28`、`StringListTypeHandler.java:25-30`）。
- 每表末尾的「对照」指 DO 字段与 B02 列逐一核对的结果。

### 2.1 product_spu

- DO `P/dal/dataobject/spu/ProductSpuDO.java:23-171`（`autoResultMap = true`）；表 `B02:3262-3301`。
- 文本：`name` varchar(128)、`keyword` varchar(256)、`introduction` varchar(256)、`description` mediumtext（富文本详情）、`pic_url` varchar(256)。
- 列表：`slider_pic_urls` varchar(2000)，`List<String>` + `JacksonTypeHandler`，JSON 数组（DO:77-78；样例 `TD:69`）；`delivery_types` varchar(255)，`List<Integer>` + `IntegerListTypeHandler`，**逗号分隔**（DO:132-133；样例 `'1'`，`TD:69`），元素取 DeliveryTypeEnum 1 快递 / 2 自提。
- 引用：`category_id`（须为二级分类）、`brand_id`、`delivery_template_id`（trade 模块的运费模板，本文未深入）。
- 金额（单位：分）：`price` NOT NULL DEFAULT -1（SKU 最低价）、`cost_price` NOT NULL DEFAULT -1、`market_price` 可空；`stock` NOT NULL DEFAULT 0（SKU 库存求和）（`B02:3281-3284`）。
- 状态与统计：`status` int（-1 / 0 / 1，见 3.1）；`spec_type` bit(1)（false 单规格 / true 多规格，DO:94-99）；`sort` NOT NULL DEFAULT 0；`give_integral` int；`sub_commission_type` bit(1)（false 默认 / true 自行设置）；`sales_count` / `virtual_sales_count` / `browse_count` int DEFAULT 0。
- 对照：一致，DB 仅多 `tenant_id`；二级索引仅 `idx_category_id(tenant_id, category_id)`（`B02:3300`）。

### 2.2 product_sku

- DO `P/dal/dataobject/sku/ProductSkuDO.java:21-133`（`autoResultMap = true`）；表 `B02:3230-3260`。
- `spu_id`；`properties` varchar(512)，`List<Property>` + `JacksonTypeHandler`（DO:45-46），元素为 `{propertyId, propertyName, valueId, valueName}`（DO:99-131），后两项是从属性表冗余的名字；单规格商品固定为「默认」属性（`propertyId = 0`、`valueId = 0`，`P/service/sku/ProductSkuServiceImpl.java:94-102`、`P/dal/dataobject/property/ProductPropertyDO.java:27-31`）；样例 `TD:102`。
- 金额（分）：`price` NOT NULL DEFAULT -1、`cost_price` NOT NULL DEFAULT -1、`market_price` 可空；`stock` int 可空；`sales_count` int。
- 其他：`bar_code` varchar(64)、`pic_url` varchar(256)、`weight` double（kg）、`volume` double（m³）、`first_brokerage_price` / `second_brokerage_price` int（分）。
- 对照：一致；索引 `idx_spu_id(tenant_id, spu_id)`。请求对象里必填的 SKU `name`（`P/controller/admin/spu/vo/ProductSkuSaveReqVO.java:15-17`）在 DO 与表中都不存在，不落库。

### 2.3 product_category

- DO `P/dal/dataobject/category/ProductCategoryDO.java:15-63`；表 `B02:3102-3124`。
- `parent_id` bigint（0 = 根分类，DO:28）、`name` varchar(255)、`pic_url` varchar(255)、`sort` int DEFAULT 0、`status` int（CommonStatusEnum 0 开启 / 1 关闭）；层级上限 2（DO:32）。
- 对照：一致；索引 `idx_parent_id`。请求对象里的 `description`（`P/controller/admin/category/vo/ProductCategorySaveReqVO.java:35`）在 DO 与表中均无对应，提交后被丢弃——源侧若有「分类描述」在 B 没有落点。

### 2.4 product_brand

- DO `P/dal/dataobject/brand/ProductBrandDO.java:15-52`；表 `B02:3057-3078`。
- `name` varchar(255)、`pic_url` varchar(255)、`sort` int DEFAULT 0、`description` varchar(1024)、`status` int（CommonStatusEnum）。
- 对照：一致；仅主键，无二级索引。

### 2.5 product_property / product_property_value

- `product_property`：`name` varchar(64)、`remark` varchar(255)（DO `P/dal/dataobject/property/ProductPropertyDO.java:14-46`；`B02:3188-3206`）；仅主键。
- `product_property_value`：`property_id` bigint、`name` varchar(128)、`remark` varchar(255)（DO `P/dal/dataobject/property/ProductPropertyValueDO.java:15-54`；`B02:3208-3228`）；索引 `idx_property_id`。
- 对照：两表均一致。

### 2.6 product_comment

- DO `P/dal/dataobject/comment/ProductCommentDO.java:21-158`（`autoResultMap = true`）；表 `B02:3126-3165`。
- 评价人：`user_id`、`user_nickname` varchar(255)、`user_avatar` varchar(1024)、`anonymous` bit(1)（匿名评价在用户端显示为「匿名用户」，`P/controller/app/comment/AppProductCommentController.java:43-47`）。
- 订单：`order_id`、`order_item_id`（后台添加的虚拟评价这两列为空、`user_id = 0`）。
- 商品冗余：`spu_id`、`spu_name` varchar(255)、`sku_id`、`sku_pic_url` varchar(256)、`sku_properties` varchar(512)（`List<ProductSkuDO.Property>` + `JacksonTypeHandler`，DO:103-104）。
- 评分：`scores` int（综合星 =（描述星 + 服务星）/ 2 向下取整，`P/convert/comment/ProductCommentConvert.java:56-61`）、`description_scores` int、`benefit_scores` int（列注释为「服务星级」）。
- 内容：`content` varchar(1024)、`pic_urls` varchar(4096)（`List<String>` + `JacksonTypeHandler`，DO:138-139）。
- 回复：`reply_status` bit(1)、`reply_user_id`（管理员 id）、`reply_content` varchar(1024)、`reply_time` datetime。
- 可见性：`visible` bit(1)（true 显示 / false 隐藏）。
- 对照：一致（没有审批状态列）；索引 `idx_spu_id_visible`、`idx_user_id_order_item_id`。

### 2.7 product_favorite / product_browse_history

- `product_favorite`：`user_id`、`spu_id`（DO `P/dal/dataobject/favorite/ProductFavoriteDO.java:15-42`；`B02:3167-3186`）；索引 `idx_user_id_spu_id`。对照一致。
- `product_browse_history`：`spu_id`、`user_id`、`user_deleted` bit(1)（可空、无默认值，`B02:3090`、`DDL-p:38`）（DO `P/dal/dataobject/history/ProductBrowseHistoryDO.java:14-40`；`B02:3080-3100`）；索引 `idx_user_id_spu_id`。对照一致。用户端列表固定按 `user_deleted = 0` 过滤，见 4.2。

### 2.8 product_statistics / trade_statistics

- `product_statistics`：`time` date ↔ `LocalDate`；`spu_id`；`browse_count`（浏览次数）、`browse_user_count`（按 `user_id` 去重的访客数）、`favorite_count`（按 `user_id` 去重）、`cart_count`、`order_count`、`order_pay_count`、`order_pay_price`（分）、`after_sale_count`、`after_sale_refund_price`（分）、`browse_convert_percent`（百分比整数，访客数为 0 时为空）（DO `S/dal/dataobject/product/ProductStatisticsDO.java:16-78`；`B02:3303-3332`）。对照一致；索引 `idx_time_spu_id`；当前 0 行（`B02:3305`）。
- `trade_statistics`：`time` datetime；`order_create_count`、`order_pay_count`、`order_pay_price`、`after_sale_count`、`after_sale_refund_price`、`brokerage_settlement_price`、`wallet_pay_price`、`recharge_pay_count`、`recharge_pay_price`、`recharge_refund_count`、`recharge_refund_price`（金额单位分）（DO `S/dal/dataobject/trade/TradeStatisticsDO.java:18-88`；`B02:5553-5583`）。对照一致；当前 0 行。该表由 `TradeStatisticsJob` 生成（`S/job/trade/TradeStatisticsJob.java:32`），取数口径属交易侧，本文不展开。

### 2.9 promotion_banner / promotion_article / promotion_article_category

- `promotion_banner`（DO `M/dal/dataobject/banner/BannerDO.java:15-65`；`B02:3387-3412`）：`title` varchar(255)、`url` varchar(512)、`pic_url` varchar(255)、`sort` int、`status` int（CommonStatusEnum）、`position` int（BannerPositionEnum 1–5）、`memo` varchar(255)、`browse_count` int（点击次数；可空、无默认，`B02:3402`）。对照一致；索引 `idx_position`。注意 `id` 字段未标 `@TableId`（BannerDO.java:28），按 MyBatis-Plus「字段名为 id 即主键」的约定工作（框架既有约定，未在仓库源码确认）。
- `promotion_article`（DO `M/dal/dataobject/article/ArticleDO.java:15-80`；`B02:3334-3364`）：`category_id`、`spu_id`（关联商品，可空）、`title` varchar(255)、`author` varchar(255)、`pic_url` varchar(255)、`introduction` varchar(500)、`browse_count` int、`sort` int、`status` int（CommonStatusEnum）、`recommend_hot` bit(1)、`recommend_banner` bit(1)、`content` varchar(8192)（不是大文本，超长即插入失败）。对照一致；索引 `idx_category_id`。
- `promotion_article_category`（DO `M/dal/dataobject/article/ArticleCategoryDO.java:15-48`；`B02:3365-3386`）：`name` varchar(64)、`pic_url` varchar(255)、`status` int、`sort` int。对照一致；仅主键。

### 2.10 promotion_coupon_template / promotion_coupon

- `promotion_coupon_template`（DO `M/dal/dataobject/coupon/CouponTemplateDO.java:27-179`；`B02:3635` 起）：`name` varchar(64)、`description` varchar(1024)、`status` int（CommonStatusEnum，创建时强制为开启）、`total_count` int（-1 不限制）、`take_limit_count` int（-1 不限制）、`take_type` int（1 / 2 / 3）、`use_price` int（分，0 不限制）、`product_scope` int（1 全部商品 / 2 指定商品 / 3 指定品类）、`product_scope_values` text（`List<Long>` + `LongListTypeHandler`，**逗号分隔**，DO:104-105；全部商品时为空）、`validity_type` int（1 固定日期 / 2 领取之后）、`valid_start_time` / `valid_end_time` datetime（固定日期用）、`fixed_start_term` / `fixed_end_term` int（天，领取之后用）、`discount_type` int（1 满减 / 2 折扣）、`discount_percent` int（1–99，80 表示 8 折）、`discount_price` int（分）、`discount_limit_price` int（分，仅折扣类型用）、`take_count` / `use_count` int NOT NULL DEFAULT 0。对照一致；仅主键。
- `promotion_coupon`（DO `M/dal/dataobject/coupon/CouponDO.java:24-143`；`B02:3598-3634`）：`template_id`、`name` varchar(64)（冗余自模板）、`status` int（1 未使用 / 2 已使用 / 3 已过期）、`user_id`、`take_type`、`use_price`、`valid_start_time` / `valid_end_time` datetime（券自身有效期，领取时按模板固化）、`product_scope`、`product_scope_values` text（逗号分隔，DO:100-101）、`discount_type`、`discount_percent`、`discount_price`、`discount_limit_price`、`use_order_id`、`use_time` datetime。对照一致；除主键与 `tenant_id` 外全部可空。索引三组（`B02` 该节）：`idx_user_id_status`、`idx_template_id_user_id` 见 `DDL-m:261-262`，`idx_status_valid_end_time` 只存在于库中、脚本里没有（库与脚本的差异，不影响迁移）。

### 2.11 promotion_diy_page

- DO `M/dal/dataobject/diy/DiyPageDO.java:18-56`（`autoResultMap = true`）；`B02:3726-3749`。
- `template_id`（关联装修模板）、`name` varchar(64)、`remark` varchar(255)、`preview_pic_urls` varchar(4096)（`List<String>` + `StringListTypeHandler`，逗号分隔，DO:50-51）、`property` mediumtext（页面装修属性，以 `String` 存 JSON 文本，无 TypeHandler，DO:55）。
- 对照一致；索引 `idx_template_id`。装修模板表 `promotion_diy_template`（`B02:3750` 起）的 DO 本文未读。

## 3. 业务状态及枚举

### 3.1 商品与通用

| 枚举 / 字段 | 取值 | 含义与使用点 | 证据 |
| --- | --- | --- | --- |
| `ProductSpuStatusEnum` → `product_spu.status` | -1 / 0 / 1 | 回收站 / 下架 / 上架；用户端只展示上架（`P/dal/mysql/spu/ProductSpuMapper.java:76`）；字典类型常量 `product_spu_status` | `P/enums/spu/ProductSpuStatusEnum.java:18-20`；`P/enums/DictTypeConstants.java:10` |
| `CommonStatusEnum` → 类目、品牌、banner、文章、文章分类、优惠券模板的 `status` | 0 / 1 | 开启 / 关闭 | `F/yudao-common/src/main/java/cn/sailstack/framework/common/enums/CommonStatusEnum.java:19-20` |
| `product_spu.spec_type` | false / true | 单规格 / 多规格；单规格 SKU 的属性固定为「默认」 | `P/dal/dataobject/spu/ProductSpuDO.java:94-99`；`P/service/sku/ProductSkuServiceImpl.java:93-103` |
| `product_spu.delivery_types` 的元素 | 1 / 2 | 快递发货 / 用户自提 | `yudao-module-mall/yudao-module-trade-api/src/main/java/cn/sailstack/module/trade/enums/delivery/DeliveryTypeEnum.java:18-19` |
| `product_comment.visible` | true / false | 显示 / 隐藏；用户端只查 `visible = true` | `P/dal/dataobject/comment/ProductCommentDO.java:107-112`；`P/controller/app/comment/AppProductCommentController.java:37` |
| `product_comment.scores` | 1–5 | 好评 ≥ 4；中评 3 ≤ x < 4；差评 < 3 | `P/dal/mysql/comment/ProductCommentMapper.java:27-41` |
| `product_comment.anonymous` / `reply_status` | bit | 是否匿名（对外显示「匿名用户」）/ 商家是否已回复 | `P/controller/app/comment/AppProductCommentController.java:43-47`；`P/service/comment/ProductCommentServiceImpl.java:119-127` |
| `product_browse_history.user_deleted` | true / false | 用户已隐藏 / 未隐藏；用户端列表固定按 false 过滤 | `P/dal/dataobject/history/ProductBrowseHistoryDO.java:38-40`；`P/controller/app/history/AppProductBrowseHistoryController.java:59` |
| 警戒库存 | 10 | 「警戒库存」Tab 与计数：`stock <= 10` 且非回收站 | `P/enums/ProductConstants.java:13`；`P/dal/mysql/spu/ProductSpuMapper.java:57-64,139-143` |
| 销量展示口径 | — | 用户端显示 `sales_count + virtual_sales_count`，按销量排序亦然 | `P/controller/app/spu/AppProductSpuController.java:62,77,104`；`P/dal/mysql/spu/ProductSpuMapper.java:80-82` |
| `ProductCommentAuditStatusEnum` | 0 / 1 / 2 | 待审核 / 审批通过 / 审批不通过。**死枚举**：模块内无任何引用，表也无对应列 | `P/enums/comment/ProductCommentAuditStatusEnum.java:18-20`（grep 无引用） |
| `ProductCommentScoresEnum` | 1–5 | 仅用于后台评价分页的 `scores` 筛选校验 | `P/enums/comment/ProductCommentScoresEnum.java:18-22`；`P/controller/admin/comment/vo/ProductCommentPageReqVO.java:35` |

字典数据：`product_spu_status` 的字典数据只在 `script/sql/install/install-all.sql` 与 `script/sql/ruoyi-vue-pro.sql` 中出现，目标库 `system_dict_data` 是否已有该字典未确认。promotion 的字典常量类为空（`M/enums/DictTypeConstants.java:8-10`），营销各枚举靠接口参数上的 `@InEnum` 校验而非字典。

### 3.2 营销

| 枚举 / 字段 | 取值 | 含义与使用点 | 证据 |
| --- | --- | --- | --- |
| `CouponStatusEnum` → `promotion_coupon.status` | 1 / 2 / 3 | 未使用 / 已使用 / 已过期 | `M/enums/coupon/CouponStatusEnum.java:18-20` |
| `CouponTakeTypeEnum` | 1 / 2 / 3 | 用户直接领取 / 管理员指定发放 / 注册自动领取 | `M/enums/coupon/CouponTakeTypeEnum.java:19-21` |
| `CouponTemplateValidityTypeEnum` | 1 / 2 | 固定日期（用 `valid_start_time` / `valid_end_time`）/ 领取之后（用 `fixed_start_term` / `fixed_end_term`，单位天） | `M/enums/coupon/CouponTemplateValidityTypeEnum.java:18-19` |
| `PromotionProductScopeEnum` | 1 / 2 / 3 | 全部商品 / 指定商品 / 指定品类 | `M/enums/common/PromotionProductScopeEnum.java:19-21` |
| `PromotionDiscountTypeEnum` | 1 / 2 | 满减（固定金额）/ 折扣（百分比） | `M/enums/common/PromotionDiscountTypeEnum.java:18-19` |
| `BannerPositionEnum` | 1–5 | 首页 / 秒杀活动页 / 砍价活动页 / 限时折扣页 / 满减送页 | `M/enums/banner/BannerPositionEnum.java:18-22` |
| `DiyPageEnum` | 1 / 2 | 首页 / 我的 | `M/enums/diy/DiyPageEnum.java:18-19` |
| 优惠券模板 `take_count` / `use_count` | — | `take_count` 随领券、删券、作废增减；`use_count` 代码从不更新（仅出现在 DO 与响应对象） | `M/dal/mysql/coupon/CouponTemplateMapper.java:44-54`；`M/service/coupon/CouponServiceImpl.java:120-122,212-215`；`M/dal/dataobject/coupon/CouponTemplateDO.java:173` |

优惠券状态流转（都是带状态条件的更新，可防并发下的重复操作）：

- 未使用 → 已使用：下单用券，同时校验当前时间在券有效期内（`M/service/coupon/CouponServiceImpl.java:58-77`；调用方 `T/service/order/handler/TradeCouponOrderHandler.java:41`）。
- 已使用 → 未使用或已过期：退回时若券已过有效期则置为已过期（`M/service/coupon/CouponServiceImpl.java:79-102`；调用方 `TradeCouponOrderHandler.java:67`）。
- 未使用 → 已过期：`CouponExpireJob` 把 `valid_end_time <= 当前时间` 的未使用券批量置为已过期（`M/job/coupon/CouponExpireJob.java:22-28`；`M/service/coupon/CouponServiceImpl.java:248-288`）。
- 未使用 / 已过期 → 逻辑删除：用户删券并回减模板 `take_count`，已使用的券不可删（`M/service/coupon/CouponServiceImpl.java:104-123`）。管理员作废：已使用的跳过，否则逻辑删除并回减 `take_count`（`:191-216`）。

秒杀 / 拼团 / 砍价 / 满减 / 积分活动各有独立的活动状态与活动商品库存表（本文未读），与商品主数据的关系只是引用 SPU / SKU ID。

## 4. 写入约束（迁移重点）

### 4.1 公共机制（17 张表相同）

| 机制 | 结论 | 证据 |
| --- | --- | --- |
| 主键生成 | `@TableId` 未指定类型，全局 `id-type: NONE`；`IdTypeEnvironmentPostProcessor` 按数据源类型决定：MySQL 等为 `AUTO`（数据库自增），仅 Oracle / PostgreSQL / Kingbase / DB2 / H2 为 `INPUT` + `@KeySequence` 序列。目标库为 MySQL 8.4.9 → **自增主键**。新增接口的请求对象带 `id` 时会原样复制到 DO，但 `AUTO` 模式下非空 ID 是否会被写入取决于 MyBatis-Plus 实现（未确认），不能据此认定可保留源 ID | `P/dal/dataobject/spu/ProductSpuDO.java:36-37`；`P/controller/admin/spu/vo/ProductSpuSaveReqVO.java:17-18`；`P/service/spu/ProductSpuServiceImpl.java:66`；`YAML:82`；`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/config/IdTypeEnvironmentPostProcessor.java:32-33,47-59`；`B02:13` |
| 审计字段填充 | `createTime` / `updateTime` / `creator` / `updater` 只在**为空时**填充：时间取当前时间，创建者 / 更新者取当前登录用户 id（无登录用户则保持空；用户端取的是否为会员 id，security 模块未深入确认）。因此经 MyBatis-Plus 插入时预设 `createTime` 可保留原始时间 | `F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/dataobject/BaseDO.java:29-49`；`…/core/handler/DefaultDBFieldHandler.java:22-46,49-62` |
| 逻辑删除 | `deleted` 为 `@TableLogic`，已删 = 1、未删 = 0；查询自动追加 `deleted = 0`，`deleteById` 实为置 `deleted = 1`。要读已删行须用 `selectByIdIncludeDeleted`（原生 `@Select`） | `BaseDO.java:51-54`；`YAML:83-84`；`P/dal/mysql/spu/ProductSpuMapper.java:27-32`；`P/dal/mysql/sku/ProductSkuMapper.java:21-25` |
| 租户字段 | DO 无 `tenantId` 字段，表有 `tenant_id NOT NULL DEFAULT 0`。租户总开关开启、`ignore-tables` 为空、本范围模块无 `@TenantIgnore`（grep 无结果）→ 17 张表全部受 MyBatis-Plus 租户行拦截器约束：查询 / 更新自动追加 `tenant_id = 当前租户`，经 MyBatis-Plus 插入自动补 `tenant_id`（拦截器行为属框架既有实现，未在仓库源码确认）。**原生 SQL 导入必须显式写 `tenant_id`，否则落入租户 0，对业务租户不可见**；B09 对此亦有同样提示（迁移数据的租户归属必须显式指定） | `P/dal/dataobject/spu/ProductSpuDO.java:31`；`B02:3269`；`YAML:362-363,375`（376-383 行是 `ignore-caches`，不是表）；`F/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/core/db/TenantDatabaseInterceptor.java:45-61,68-81`；`…/tenant/config/YudaoTenantAutoConfiguration.java:53,75-82`；`B09:162` |
| 唯一索引 | 本范围 17 张表除主键外**没有唯一索引**；模块内也没有任何 `DuplicateKeyException` 处理（grep 无结果）→ 唯一性完全依赖代码查重，导入数据须自行去重 | `B02:18`；`DDL-p:29,44-45,64-65,100-102,116-117,131,146-147,174-175,213-214`；`DDL-m:37-38,55,75-76,260-262,297,358-359`；`DDL-s:34-35,59-60` |
| 外键与严格模式 | 业务表之间没有外键约束（外键只在 Quartz 表）；库为 utf8mb4_unicode_ci，`sql_mode` 含 `STRICT_TRANS_TABLES` → 超长字符串不会静默截断，而是插入失败；`datetime` 不带时区，实例时区为 `SYSTEM` | `B02:13-17` |

**B02 阅读注意**：其索引表的「唯一」列对普通二级索引显示「是」、对主键显示「否」（如 `B02:3099-3100`），与概览 `B02:18` 及建表脚本（全部为普通 `KEY`，无 `UNIQUE`）矛盾，判断该列实为 MySQL 的「非唯一」标志。阅读 B02 时应按「是 = 非唯一索引」理解。

### 4.2 逐表约束

| 表 | 必填与默认值 | 代码中的唯一性假定与校验 | 证据 |
| --- | --- | --- | --- |
| `product_category` | 接口必填 `parentId` / `name` / `picUrl` / `status`；DB 业务列全部可空 | **名称不查重**（同名分类可并存）。约束：父分类必须是根分类（`parentId = 0`）、不能以自身为父、层级 ≤ 2；删除需无子分类且未绑定 SPU | `P/controller/admin/category/vo/ProductCategorySaveReqVO.java:16-32`；`P/service/category/ProductCategoryServiceImpl.java:42-68,87-101`；`B02:3110-3119` |
| `product_brand` | 接口必填 `name` / `picUrl` / `sort` / `status`；DB 业务列全部可空，`sort` DEFAULT 0 | `name` 唯一（`validateBrandNameUnique` → `selectOne(name)`）；商品引用时要求品牌存在且未停用 | `P/controller/admin/brand/vo/ProductBrandBaseVO.java:16-32`；`P/service/brand/ProductBrandServiceImpl.java:71-84,101-110`；`P/dal/mysql/brand/ProductBrandMapper.java:30-32`；`B02:3065-3074` |
| `product_property` | 接口 `name` 必填；DB 全部可空 | `name` 唯一：创建时同名**直接返回已有 ID**，更新时同名抛错；改名会全表扫描 `product_sku` 回写冗余名 | `P/service/property/ProductPropertyServiceImpl.java:46-49,63-67,73`；`P/dal/mysql/property/ProductPropertyMapper.java:20-22` |
| `product_property_value` | 接口 `propertyId` / `name` 必填；DB 全部可空 | `(property_id, name)` 唯一，语义同上 | `P/service/property/ProductPropertyValueServiceImpl.java:41-45,57-61,67`；`P/dal/mysql/property/ProductPropertyValueMapper.java:21-25` |
| `product_spu` | 接口必填 `name` / `keyword` / `introduction` / `description` / `categoryId` / `brandId` / `picUrl` / `sort` / `specType` / `deliveryTypes` / `giveIntegral` / `subCommissionType`；DB：`sort` NOT NULL DEFAULT 0，`price` / `cost_price` NOT NULL DEFAULT -1，`stock` NOT NULL DEFAULT 0 | **名称不查重**。校验：分类存在、开启且为二级；品牌存在且未停用；配送方式属于枚举。`price` / `market_price` / `cost_price` 取 SKU 最小值、`stock` 取 SKU 合计，由代码推导而非用户填写 | `P/controller/admin/spu/vo/ProductSpuSaveReqVO.java:20-80`；`P/service/spu/ProductSpuServiceImpl.java:60-64,104-112,126-132`；`B02:3270-3291` |
| `product_sku` | 接口必填 `price`（≥ 0）/ `picUrl` / `stock`（`name` 也必填但不落库）；DB：`price` / `cost_price` NOT NULL DEFAULT -1，`stock` 可空 | 同一 SPU 内**属性值组合不重复**（编辑时以此组合作为 SKU 身份键）；单个 SKU 内属性不重复；各 SKU 属性数一致 | `P/controller/admin/spu/vo/ProductSkuSaveReqVO.java:15-41`；`P/service/sku/ProductSkuServiceImpl.java:105-143,219-254`；`P/convert/sku/ProductSkuConvert.java:47-54`；`B02:3238-3255` |
| `product_comment` | 后台接口必填 `userNickname` / `userAvatar` / `skuId` / `descriptionScores` / `benefitScores` / `content`，图片 ≤ 9 张；DB 业务列全部可空 | `(user_id, order_item_id)` 唯一（订单评价查重 → `selectOne`）；`user_id`、`visible`、`anonymous`、`scores` 由代码改写，不取调用方传值 | `P/controller/admin/comment/vo/ProductCommentCreateReqVO.java:15-41`；`P/service/comment/ProductCommentServiceImpl.java:86-91`；`P/convert/comment/ProductCommentConvert.java:26-54`；`B02:3132-3159` |
| `product_favorite` | DB 业务列全部可空 | `(user_id, spu_id)` 唯一（创建、删除、判断是否已收藏都先 `selectOne`）；不校验 SPU 是否存在 | `P/service/favorite/ProductFavoriteServiceImpl.java:31-51,63-66`；`P/dal/mysql/favorite/ProductFavoriteMapper.java:15-18` |
| `product_browse_history` | DB 业务列全部可空，`user_deleted` 无默认值 | `(user_id, spu_id)` 只保留一条未删除记录（用 `selectFirstOne`，重复时取第一条）；每用户最多 100 条；未登录不记录。**疑似缺陷**：新建时不设置 `user_deleted`，落库为 NULL，而用户端列表按 `user_deleted = 0` 过滤，NULL 行不会出现（仅记录，未修改、未运行验证） | `P/service/history/ProductBrowseHistoryServiceImpl.java:24,32-46,50-52`；`P/dal/mysql/history/ProductBrowseHistoryMapper.java:23-26`；`P/controller/app/history/AppProductBrowseHistoryController.java:59`；`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/query/LambdaQueryWrapperX.java:51-56` |
| `product_statistics` | DB 业务列全部可空 | `(time, spu_id)` 业务唯一；Job 发现当天已有数据即整天跳过 | `S/service/product/ProductStatisticsServiceImpl.java:88-92`；`B02:3311-3322` |
| `promotion_banner` | 接口必填 `title` / `url` / `picUrl` / `position` / `sort` / `status`；DB 业务列全部可空 | 不查重。创建不设置 `browse_count` → 落库 NULL；点击累加语句是 `browse_count = browse_count + 1`，对 NULL 不生效 | `M/controller/admin/banner/vo/BannerBaseVO.java:20-43`；`M/service/banner/BannerServiceImpl.java:31-38`；`M/dal/mysql/banner/BannerMapper.java:29-33` |
| `promotion_article` | 接口必填 `categoryId` / `spuId` / `title` / `picUrl` / `sort` / `status` / `recommendHot` / `recommendBanner` / `content`；DB 业务列全部可空 | 标题可重复（按标题取文章时取最后一条）；校验分类存在，**不校验** `spuId` 是否存在；创建强制 `browse_count = 0` | `M/controller/admin/article/vo/article/ArticleBaseVO.java:16-55`；`M/service/article/ArticleServiceImpl.java:39-46,77-82,90-93` |
| `promotion_article_category` | 接口必填 `name` / `status` / `sort`；DB 业务列全部可空 | 不查重；删除需无关联文章 | `M/controller/admin/article/vo/category/ArticleCategoryBaseVO.java:16-28`；`M/service/article/ArticleCategoryServiceImpl.java:55-67` |
| `promotion_coupon_template` | 接口必填 `name` / `totalCount` / `takeLimitCount` / `takeType` / `usePrice` / `productScope` / `validityType` / `discountType`，另有按商品范围、日期类型、折扣类型的条件必填；DB：`take_count` / `use_count` NOT NULL DEFAULT 0 | **名称不查重**。创建时状态强制为开启；用户领取类模板要求 `takeLimitCount <= totalCount`，更新时 `totalCount` 不得小于已领取数；商品范围引用的 SPU / 分类必须存在（SPU 还须在上架状态，分类须开启且为二级） | `M/controller/admin/coupon/vo/template/CouponTemplateBaseVO.java:33-150`；`M/service/coupon/CouponTemplateServiceImpl.java:53-66,76-82,113-129`；`P/service/spu/ProductSpuServiceImpl.java:143-151`；`P/service/category/ProductCategoryServiceImpl.java:111-134` |
| `promotion_coupon` | 无对外创建接口；DB 除主键与 `tenant_id` 外全部可空 | 字段全部从模板冗余；新券状态固定为未使用；有效期按模板在领取时刻固化 | `M/convert/coupon/CouponConvert.java:32-54`；`M/service/coupon/CouponServiceImpl.java:132-145` |
| `promotion_diy_page` | 创建后 `property` 固定为 `{}`；DB 业务列全部可空 | 仅「无模板的基础页面」名称唯一 | `M/service/diy/DiyPageServiceImpl.java:38-46,66-80` |

## 5. Service 副作用

检索范围与方法：对 product、statistics 两个模块及 promotion 的 banner / article / coupon / diy 代码检索缓存注解与 Redis、搜索引擎、消息队列、短信、微信、定时任务、事件监听等关键字。结果：**没有**缓存（`@Cacheable` 等 / Redis）、搜索引擎、消息队列、短信、微信同步；实际存在的联动只有下列几类。

### 5.1 创建 / 更新商品

| 操作 | 事务 | 联动与副作用 | 证据 |
| --- | --- | --- | --- |
| 新增 `createSpu` | 有 | 校验分类、品牌、SKU → 由 SKU 推导 SPU 的价格与库存 → 插 SPU → 插 SKU。`status` 强制为上架，`salesCount` / `browseCount` 置 0（**请求里传了销量也会被覆盖**）；SKU 的 `salesCount` 置 0 | `P/service/spu/ProductSpuServiceImpl.java:56-75,104-119`；`P/service/sku/ProductSkuServiceImpl.java:146-150` |
| 编辑 `updateSpu` | 有 | 保留原状态；按「属性值组合键」对 SKU 三向比对：匹配的更新、新组合插入、不再出现的**逻辑删除**；请求未带的字段（销量、浏览量等）保持原值（MyBatis-Plus 更新默认忽略空字段，`YAML` 未覆盖该策略） | `P/service/spu/ProductSpuServiceImpl.java:77-95`；`P/service/sku/ProductSkuServiceImpl.java:219-254`；`P/convert/sku/ProductSkuConvert.java:47-54` |
| 改状态 `updateSpuStatus` | 有 | 只改状态。代码注释留有「参与活动中的商品不允许下架」的待办，当前无校验 | `P/service/spu/ProductSpuServiceImpl.java:246-256` |
| 删除 `deleteSpu` | 有 | 仅回收站状态可删，连带逻辑删除其 SKU | `P/service/spu/ProductSpuServiceImpl.java:160-177` |
| 属性名 / 属性值改名 | 属性名改名有；属性值改名无 | 全表扫描 `product_sku`，改写 JSON 内冗余名称后批量更新 | `P/service/sku/ProductSkuServiceImpl.java:170-217`；`P/service/property/ProductPropertyServiceImpl.java:58-74`；`P/service/property/ProductPropertyValueServiceImpl.java:53-68` |

### 5.2 浏览、收藏、评价、内容

| 触发 | 行为 | 证据 |
| --- | --- | --- |
| 用户端打开商品详情 | 每次请求 `browse_count + 1`（不去重）；已登录用户写浏览记录：同商品旧记录逻辑删除后新增一行（新 ID、新时间），每用户超过 100 条删最早一条 | `P/controller/app/spu/AppProductSpuController.java:99,101`；`P/dal/mysql/spu/ProductSpuMapper.java:172-177`；`P/service/history/ProductBrowseHistoryServiceImpl.java:29-54` |
| 收藏 / 取消收藏 | 只插入或逻辑删除一行，不改任何计数 | `P/service/favorite/ProductFavoriteServiceImpl.java:31-51` |
| 评价 | 只插入一行；不更新 SPU 上任何评分 / 评价数（SPU 无此类字段） | `P/service/comment/ProductCommentServiceImpl.java:51-78` |
| banner 点击、文章浏览 | 各自 `browse_count + 1` | `M/dal/mysql/banner/BannerMapper.java:29-33`；`M/dal/mysql/article/ArticleMapper.java:50-54` |

### 5.3 价格与库存的读写位置

| 项 | 位置 | 说明 |
| --- | --- | --- |
| SPU 的 `price` / `market_price` / `cost_price` / `stock` 初值 | `createSpu` / `updateSpu` | 取 SKU 最小价 / 库存合计（`P/service/spu/ProductSpuServiceImpl.java:104-112`） |
| SKU 的 `price` / `stock` 初值 | `createSkuList` / `updateSkuList` | 新增或编辑商品时整体写入（`P/service/sku/ProductSkuServiceImpl.java:146-150,219-254`） |
| 下单扣库存、加销量 | trade `beforeOrderCreate` → `ProductSkuApi.updateSkuStock` → `ProductSkuServiceImpl.updateSkuStock` | `stock = stock - n, sales_count = sales_count + n`，条件 `stock >= n`，否则抛「库存不足」；随后按 SKU 归属汇总同步 SPU（`T/service/order/handler/TradeProductSkuOrderHandler.java:26-29`；`P/api/sku/ProductSkuApiImpl.java:46-49`；`P/service/sku/ProductSkuServiceImpl.java:256-277`；`P/dal/mysql/sku/ProductSkuMapper.java:61-70`；`P/dal/mysql/spu/ProductSpuMapper.java:101-117`） |
| 取消订单 / 售后回滚 | 同上入口 | 反向：`stock = stock + n, sales_count = sales_count - n`（`TradeProductSkuOrderHandler.java:31-44`；`ProductSkuMapper.java:45-52`） |
| 下单读价 | trade 计价服务 | 经 `productSkuApi.getSkuList` 等读取，交易侧计价本文未深入（`T/service/price/TradePriceServiceImpl.java:85,101,107`） |

### 5.4 统计、定时任务、事件

| 触发 | 行为 | 证据 |
| --- | --- | --- |
| `ProductStatisticsJob`（按租户并行，参数 = 统计天数，默认统计昨天起 1 天） | 逐日、逐 SPU 聚合浏览记录（浏览次数、去重访客）、收藏（去重用户）、购物车、订单项、售后，写入 `product_statistics`；**该日已有数据则整天跳过**；子查询不过滤 `deleted`；访客数为 0 时转化率为空 | `S/job/product/ProductStatisticsJob.java:30-45`；`S/service/product/ProductStatisticsServiceImpl.java:83-115`；`yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/product/ProductStatisticsMapper.xml:8-104`；`F/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/core/job/TenantJobAspect.java:40-44` |
| `CouponExpireJob` | 把已到期的未使用券置为已过期 | `M/job/coupon/CouponExpireJob.java:22-28`；`M/service/coupon/CouponServiceImpl.java:248-288` |
| 会员创建事件（事务提交后异步） | 给新会员发放所有「注册领取」且开启的模板券，并增加模板 `take_count` | `MEM/service/user/MemberUserServiceImpl.java:115,136,140-145`；`MEM/mq/producer/user/MemberUserProducer.java:27`；`M/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-30`；`M/service/coupon/CouponServiceImpl.java:218-246` |
| 领券 / 管理员发券 | 校验领取方式、剩余数量、每人限领；`take_count` 带条件增减（`take_count < total_count` 或 `total_count = -1`） | `M/service/coupon/CouponServiceImpl.java:132-145,297-343`；`M/dal/mysql/coupon/CouponTemplateMapper.java:44-54` |

`TradeStatisticsJob`（`S/job/trade/TradeStatisticsJob.java:32`）生成 `trade_statistics`，取数口径属交易侧，本文不展开。

### 5.5 导入历史数据时的取舍

必须避免（否则数据被改写或产生额外副作用）：

1. 用 `createSpu` 导商品：丢失创建时间、上下架状态、销量、浏览量。
2. 用 `createBrowseHistory` 导浏览记录：每人只留 100 条、时间变为导入时刻、同商品旧记录被删。
3. 用 `takeCoupon` 导优惠券：改 `take_count`、按导入时刻计算「领取之后」类券的有效期、受每人限领与剩余数量条件约束。
4. 会员导入走会发布「会员创建事件」的路径：每个导入会员都会被发放新人券（需与会员迁移方案协调）。
5. 导入中途运行 `CouponExpireJob` / `ProductStatisticsJob`：前者把半批券置为过期，后者因「当天已有数据即跳过」留下不完整的统计日。
6. 用「改属性名」的接口同步属性：会全表回写 `product_sku`。

必须由导入程序补写（运行时代码不会代劳）：

1. `tenant_id`（SQL 方式）；`deleted` 保留源逻辑删除状态（浏览记录尤其如此，见 6.1）。
2. `product_spu`：`price` / `market_price` / `cost_price` = 对应 SKU 的最小值，`stock` = SKU 库存合计（与 5.1 推导口径一致，否则后台「已售空」「警戒库存」Tab 判断失真）；`sales_count`、`virtual_sales_count`、`browse_count`、`status` 取源值。
3. `product_sku.sales_count`；`price` / `cost_price` 不得留空（会落成 -1），`stock` 建议显式写数值而非留空。
4. `promotion_banner.browse_count`、`product_browse_history.user_deleted`、`product_comment.visible` 均不可为 NULL。
5. `promotion_coupon_template.take_count` = 该模板下的券行数（领券条件与限领判断都依赖它）；`use_count` 代码不维护，取源值或 0。
6. `product_statistics`：在浏览记录、收藏、订单数据带**原始 `create_time`** 导入后，执行 `ProductStatisticsJob`（参数 = 需回填的天数）生成；或由导入程序按同一口径直接写入。

## 6. 历史数据导入方式建议

### 6.1 分对象建议

三种方式的取舍（适用于全部对象）：

- 走现有 Service / 接口：校验齐全、零新代码，但数据会被改写（见 5.5），只适合少量、不在乎 ID 与时间的数据。
- 专用导入服务：在模块内新增一次性服务，构造 DO 后经 Mapper 批量插入。优点：由框架自动补 `tenant_id` / `deleted` / 时间，列表字段格式由 TypeHandler 保证，列名与 DO 一致，可在插入前复用现有校验。代价：需要编写、评审并随版本发布一次性代码；`insertBatch` 底层是 JDBC 批处理（`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/mapper/BaseMapperX.java:458-466`），大批量下速度不如多值 INSERT。
- 受控 SQL：生成脚本，经评审、试跑、对账后在窗口期执行。优点：可显式写 `id` / `tenant_id` / `create_time` / `deleted`，确定性强、速度快。代价：绕过全部 Service 校验，JSON 与逗号分隔格式、列名、租户、逻辑删除值全靠脚本保证。

| 对象 | 建议 | 理由 | 风险 / 前置条件 |
| --- | --- | --- | --- |
| 类目 | 受控 SQL；先父后子两遍写入 | Service 无副作用也无查重，没有额外收益 | 须保留源 ID 或建立映射表（SPU、优惠券范围都引用它）；源层级 > 2 的数据无处可放；`status` 需显式写 |
| 品牌 | 受控 SQL；导入前按名称合并 | Service 仅多一次查重 | 同名品牌并存会使后台按名称 `selectOne` 命中多行 |
| 属性名 / 属性值 | 受控 SQL；先按 `name` 与 `(property_id, name)` 去重 | `createProperty` 遇同名会静默返回已有 ID，不适合批量导入 | ID 被 `product_sku.properties`、`product_comment.sku_properties` 冗余引用；单规格 SKU 固定写「默认」属性 |
| SPU | 需保留源 ID 时用受控 SQL；允许重新编号时专用导入服务更稳妥 | 两条路都必须避开 `createSpu`（见 5.1） | 须补写价格 / 库存推导与统计字段；JSON 与逗号分隔格式；`name` ≤ 128、`keyword` / `introduction` ≤ 256、`slider_pic_urls` ≤ 2000 字符；ID 策略须与订单、收藏、评价、活动等引用方一致 |
| SKU | 随 SPU 同批、同方式 | 与 SPU 是一个事务单元 | `price` / `cost_price` 留空会落成 -1；`properties` 内 `propertyId` / `valueId` 需映射为 B 侧 ID；多属性 SKU 的 `properties` 易超 512 字符 |
| 评价 | 受控 SQL | 两个 Service 入口都会改写数据（后台入口 `userId = 0`；订单入口重算 `scores`；都不保留时间） | `user_id` 需映射为 B 侧会员 ID；`(user_id, order_item_id)` 须去重；`visible` 须显式写；`order_id` / `order_item_id` 指向未迁移的订单时仅影响展示（无外键） |
| 收藏 | 受控 SQL | Service 仅插一行，但要求登录上下文且不保留时间 | `(user_id, spu_id)` 须去重；SPU 不存在的记录可过滤，保留也不报错（列表查询会跳过缺失的 SPU，`F/yudao-common/src/main/java/cn/sailstack/framework/common/util/collection/CollectionUtils.java:94`） |
| 浏览记录 | 受控 SQL，保留原始 `create_time` 与 `deleted` | `createBrowseHistory` 会裁剪到 100 条 / 人并把时间改成当前 | 每行代表一次浏览：被顶替的旧行是逻辑删除态，是否整表迁移（含已删行）取决于是否需要还原历史每日浏览量；`user_deleted` 必须显式写 0 / 1 |
| banner | 受控 SQL 或 Service 均可 | 无副作用、无查重 | 用户端列表不按状态过滤（`M/dal/mysql/banner/BannerMapper.java:35-37`）→ 关闭状态的 banner 也会展示，只应导入需要展示的记录；`browse_count` 不可为 NULL |
| 文章 / 文章分类 | 受控 SQL | Service 要求 `spuId` 非空、强制 `browse_count = 0` | 用户端列表与分页不按状态过滤（`M/dal/mysql/article/ArticleMapper.java:35-38,45-47`）→ 关闭的文章也会展示；`content` ≤ 8192 字符；先分类后文章 |
| 优惠券模板 | 受控 SQL（或 Service 创建后再回写） | Service 创建强制开启、无法带入 `take_count` | `product_scope_values` 内的 SPU / 分类 ID 需映射；`take_count` 须与券行数一致；已过期的固定日期模板可导入，用户端可领列表会自动排除 |
| 优惠券 | 受控 SQL | `takeCoupon` 会改 `take_count`、按当前时间算有效期、校验限领 | `template_id` / `user_id` / `use_order_id` 需映射；冗余字段须按模板回填；源侧「已过期但状态仍为未使用」的券导入后由 `CouponExpireJob` 统一置为过期 |
| 商品统计 | 优先在上述数据导入完成后执行 `ProductStatisticsJob` 回填（口径与官方一致）；无法回填的日期再考虑受控 SQL | Job 逐日聚合（见 5.4） | 依赖浏览记录、收藏、购物车、订单、售后的 `create_time` 与 `tenant_id`；待回填的日期须无既有数据（当前 0 行，`B02:3305`） |
| DIY 页面 | 不建议原样迁移 `property`；由 B 侧重新装修，或用专用服务重写其中的 ID 引用 | `property` 是页面装修 JSON，本文未解析其结构，其中引用的商品 / 分类 / 文章 ID（未确认具体字段）在 ID 重映射后会失效 | 与 `promotion_diy_template` 配套，模板不在本文范围 |

导入顺序（数据库层无外键约束，顺序只是逻辑依赖）：类目 → 品牌 → 属性名 → 属性值 → SPU → SKU → 优惠券模板 → 优惠券；评价、收藏、浏览记录、banner、文章分类、文章在 SPU 之后；最后回填商品统计。

### 6.2 目标库现状与前置事项

1. **现存数据**：B09 已证实目标库现有数据全部是 2026-11-27 18:59 由脚本写入的测试数据、全部在租户 1，并把「若不清理会与迁移数据混在一起」列为风险 TB-01（`B09:11,15,159`）。本文独立核对结论一致：B02 中各表行数与 `TDC` 的固定 ID 区段大小逐一相等——`product_spu` 30 行（`B02:3264`；区段 20001–20030，`TDC:35`）、`product_sku` 60 行（`B02:3232`；30001–30060，`TDC:33`）、`product_category` 10 行（`B02:3104`；1001–1010，`TDC:43`）、`product_brand` 3 行（`B02:3059`；1101–1103，`TDC:41`）、`product_property` 3 行（`B02:3190`；1201–1203，`TDC:39`）、`product_property_value` 7 行（`B02:3210`；1301–1307，`TDC:37`）、`product_comment` 10 行（`B02:3128`；40001–40010，`TDC:21`）、`product_favorite` 10 行（`B02:3169`；50001–50010，`TDC:19`）、`product_browse_history` 10 行（`B02:3082`；51001–51010，`TDC:17`）、`promotion_coupon_template` 10 行（`B02:3637`；6001–6010，`TDC:31`）、`promotion_coupon` 10 行（`B02:3600`；6101–6110，`TDC:29`），且自增游标恰为区段上限 +1。banner、文章、文章分类、DIY 页面为 0 行。
2. **需协调方确认的矛盾**：`TD:7` 自述「仅限开发 / 测试环境的专用库；禁止导入生产库」，`TDC:7` 把 `qdp-pro` 称作专用测试库、`TDC:9` 写明「禁止在开发库、共享测试库、生产库执行」；而 `B02:5`、`B09:4` 记录目标库 `qdp-pro` 已被用户确认为生产目标库。两种说法不能同时成立，需先澄清，再决定这批测试数据是清理、保留还是隔离。
3. **清理手段**：仓库自带的 `TDC` 是按固定 ID 区段 + `tenant_id = 1` 的 DELETE 脚本，带库名与会话变量双重保护；是否可用于目标库不在本文判断范围（本文未执行任何脚本）。
4. **ID 冲突**：无论保留源 ID 还是重新编号，都要避开上述区段（1001–1010、1101–1103、1201–1203、1301–1307、20001–20030、30001–30060、40001–40010、50001–50010、51001–51010、6001–6010、6101–6110），并确认自增游标高于迁移后的最大 ID。
5. **导入窗口**：停用或避开 `CouponExpireJob`、`ProductStatisticsJob`；若会员迁移会触发注册赠券，先停用「注册领取」类模板。

## 7. 源码依据索引

| 结论 | 证据（路径:行号） |
| --- | --- |
| mall 各模块为 yudao-server 生效依赖 | `yudao-server/pom.xml:38,44,51,56,61,66,72,79` |
| 本范围 DO 均继承 BaseDO、无 tenantId 字段 | `P/dal/dataobject/spu/ProductSpuDO.java:31`；`F/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/core/db/TenantBaseDO.java:14-19` |
| 表有 tenant_id NOT NULL DEFAULT 0 | `B02:3064,3087,3109,3133,3174,3195,3215,3237,3269,3310` |
| 租户开启、忽略表为空 | `YAML:362-363,375` |
| 租户拦截器的忽略判定与注册 | `F/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/core/db/TenantDatabaseInterceptor.java:45-61,68-81`；`F/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/config/YudaoTenantAutoConfiguration.java:53,75-82` |
| 统计 SQL 直接依赖 tenant_id | `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/product/ProductStatisticsMapper.xml:14-16,32-34,100-102` |
| 自增主键 | `YAML:82`；`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/config/IdTypeEnvironmentPostProcessor.java:32-33,47-59`；`B02:13` |
| 审计字段为空才填充 | `F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/handler/DefaultDBFieldHandler.java:22-46,49-62` |
| 逻辑删除值 1 / 0 | `YAML:83-84`；`F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/dataobject/BaseDO.java:51-54` |
| 除主键外无唯一索引 | `B02:18`；`DDL-p:29,44-45,64-65,100-102,116-117,131,146-147,174-175,213-214` |
| 无 DuplicateKeyException 处理、无 @TenantIgnore | product / promotion / statistics 三个模块 `src/main` 下检索无结果 |
| 新增商品强制上架、销量浏览量清零 | `P/service/spu/ProductSpuServiceImpl.java:104-119`；`P/service/sku/ProductSkuServiceImpl.java:146-150` |
| 编辑商品对 SKU 三向比对 | `P/service/sku/ProductSkuServiceImpl.java:219-254`；`P/convert/sku/ProductSkuConvert.java:47-54` |
| 库存与销量联动口径 | `P/dal/mysql/sku/ProductSkuMapper.java:45-70`；`P/dal/mysql/spu/ProductSpuMapper.java:101-117`；`T/service/order/handler/TradeProductSkuOrderHandler.java:26-44` |
| 浏览量与浏览记录写入 | `P/controller/app/spu/AppProductSpuController.java:99,101`；`P/service/history/ProductBrowseHistoryServiceImpl.java:24-54` |
| 品牌名 / 属性名 / 属性值查重 | `P/service/brand/ProductBrandServiceImpl.java:71-84`；`P/service/property/ProductPropertyServiceImpl.java:46-49,63-67`；`P/service/property/ProductPropertyValueServiceImpl.java:41-45,57-61` |
| 类目不查重及层级约束 | `P/service/category/ProductCategoryServiceImpl.java:42-101` |
| 收藏 / 评价查重 | `P/dal/mysql/favorite/ProductFavoriteMapper.java:15-18`；`P/dal/mysql/comment/ProductCommentMapper.java:54-58` |
| 评价 scores 计算与虚拟评价 | `P/convert/comment/ProductCommentConvert.java:26-61` |
| 列表字段两种落库格式 | `F/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/core/type/LongListTypeHandler.java:24-29`；`…/type/IntegerListTypeHandler.java:24-28`；`…/type/StringListTypeHandler.java:25-30`；`P/dal/dataobject/spu/ProductSpuDO.java:77-78,132-133`；`TD:69,102` |
| 商品统计 Job 聚合口径与跳过规则 | `S/service/product/ProductStatisticsServiceImpl.java:83-115`；`yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/product/ProductStatisticsMapper.xml:8-104` |
| 优惠券模板创建强制开启 | `M/service/coupon/CouponTemplateServiceImpl.java:53-66` |
| 优惠券字段由模板冗余、有效期固化 | `M/convert/coupon/CouponConvert.java:32-54` |
| 注册赠券事件链 | `MEM/service/user/MemberUserServiceImpl.java:115,136,140-145`；`M/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-30` |
| banner / 文章用户端列表不过滤状态 | `M/dal/mysql/banner/BannerMapper.java:35-37`；`M/dal/mysql/article/ArticleMapper.java:35-38,45-47` |
| banner 创建不写 browse_count | `M/service/banner/BannerServiceImpl.java:31-38`；`M/dal/mysql/banner/BannerMapper.java:29-33` |
| 请求对象字段在表中无落点 | `P/controller/admin/category/vo/ProductCategorySaveReqVO.java:35`；`P/controller/admin/spu/vo/ProductSkuSaveReqVO.java:15-17`；`P/enums/comment/ProductCommentAuditStatusEnum.java:18-20` |
| 目标库现存数据为测试数据、在租户 1 | `B09:11,15,159`；行数与区段对照：`B02:3059,3082,3104,3128,3169,3190,3210,3232,3264,3600,3637` 与 `TDC:17-43` |
| 测试数据脚本的环境限制 | `TD:7`；`TDC:7,9` |

### 7.1 未确认项

1. MyBatis-Plus 3.5.17（`yudao-dependencies/pom.xml:26`）的内部行为未在仓库源码中核对：`selectOne` 命中多行是否抛异常；`IdType.AUTO` 下预设非空 ID 是否会被写入；租户拦截器对 INSERT 补列的细节；`updateById` 忽略空字段。
2. 目标库现存数据即测试数据一事由 B09 的只读查询证实，本文仅做了行数与区段的间接核对，未连库。
3. `system_dict_data` 是否已有 `product_spu_status` 字典数据。
4. `delivery_template_id` 指向的运费模板表及其数据是否在迁移范围（trade 侧）。
5. `promotion_diy_page.property` JSON 内引用了哪些 ID 字段（未解析结构）。
6. `docs/modules/mall/*.md`（api-spu.md、data-model.md 等）未与代码对照，可能过期。
7. 用户端写入时 `creator` / `updater` 的取值（security 模块未深入）。
8. `B02:5` 引用的 `待确认问题.md` 在 `docs/migration/phase-02-target-analysis/` 下未找到。
9. A 商城侧的数据形态（字段、枚举、量级）不在本文范围，第 6 章的建议均以 B 侧约束为依据。
