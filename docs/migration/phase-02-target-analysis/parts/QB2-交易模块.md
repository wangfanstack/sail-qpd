# QB2 B 商城交易模块

> 阶段 2 / T2-01、T2-04；执行者：backend-analyst；日期：2026-11-30；基准：22:17 工作区；证据为相对 E:\yudao-pro 的路径:行号

路径缩写（下文证据均按此表展开）：

| 缩写 | 路径 |
| --- | --- |
| `T/` | `yudao-module-mall/yudao-module-trade/src/main/java/cn/sailstack/module/trade/` |
| `TE/` | `yudao-module-mall/yudao-module-trade-api/src/main/java/cn/sailstack/module/trade/` |
| `P/` | `yudao-module-pay/src/main/java/cn/sailstack/module/pay/` |
| `FT/` | `yudao-framework/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/` |
| `FM/` | `yudao-framework/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/` |
| `DDL` / `PAYDDL` | `script/sql/mall/2026_11_27-mall-trade-create_table.sql` / `script/sql/pay/2026_11_27-pay-create_table.sql` |
| `B02` / `B09` / `YAML` | `docs/migration/phase-02-target-analysis/B02-数据库完整结构.md` / `docs/migration/phase-02-target-analysis/B09-实际数据抽样分析.md` / `yudao-server/src/main/resources/application.yaml` |

说明：本报告只读完成，未连接数据库、未运行构建与测试；凡属静态推断而未经运行验证的结论均标注「静态推断」，无法确认的标注「未确认」。未标注文件名的行号，均指同一单元格或同一条目中最近一次出现的文件。

## 1. 模块与调用链

交易模块分层为 `Controller → Service → Mapper → DO`，无 Manager 层；订单生命周期通过 `TradeOrderHandler` 钩子扩展（`T/service/order/handler/TradeOrderHandler.java:24-84`），共 9 个实现类，覆盖下单前/后、支付后、取消后、订单项取消后、发货前/后、收货后。

| 实体 | Controller（admin） | Controller（app） | Service | DO | Mapper → 表 |
| --- | --- | --- | --- | --- | --- |
| 订单 | `T/controller/admin/order/TradeOrderController.java:37`（/trade/order）：page :52、get-detail :80、delivery :110、update-remark :118、update-price :126、update-address :134、pick-up-by-id :142、pick-up-by-verify-code :151 | `T/controller/app/order/AppTradeOrderController.java:41`：settlement :60、create :74、update-paid :81（@PermitAll，支付回调）、get-detail :90、receive :163、cancel :171、delete :179 | 写：`TradeOrderUpdateService`（`T/service/order/TradeOrderUpdateService.java:33-227`，实现 `T/service/order/TradeOrderUpdateServiceImpl.java:97`）；读：`T/service/order/TradeOrderQueryServiceImpl.java:63-248` | `T/dal/dataobject/order/TradeOrderDO.java:30` | `T/dal/mysql/order/TradeOrderMapper.java:22-138` → trade_order |
| 订单项 | 无独立写接口，随订单详情返回 | item/get :189、item/create-comment :197 | 构建与售后状态 `TradeOrderUpdateServiceImpl.java:237-240、863-920`，评价 :923-955 | `T/dal/dataobject/order/TradeOrderItemDO.java:21` | `T/dal/mysql/order/TradeOrderItemMapper.java:21-56` → trade_order_item |
| 订单日志 | 随 get-detail 返回（`TradeOrderController.java:97`） | 无 | `@TradeOrderLog` 切面 `T/framework/order/core/aop/TradeOrderLogAspect.java:64-97` → `T/service/order/TradeOrderLogServiceImpl.java:25-32` | `TradeOrderLogDO.java:16` | `TradeOrderLogMapper.java:13-17` → trade_order_log |
| 购物车 | 无 | `T/controller/app/cart/AppCartController.java:23`：add :34、update-count :40、update-selected :47、reset :54、delete :62、get-count :69、list :75 | `T/service/cart/CartServiceImpl.java:35`（:46-196） | `T/dal/dataobject/cart/CartDO.java:15` | `T/dal/mysql/cart/CartMapper.java:19-60` → trade_cart |
| 售后 | `T/controller/admin/aftersale/AfterSaleController.java:41`：page :57、get-detail :73、agree :94、disagree :103、receive :111、refuse :120、refund :129、update-refunded :138（@PermitAll，退款回调） | `T/controller/app/aftersale/AppAfterSaleController.java:26`：page :34、get :41、create :49、delivery :55、cancel :62 | `T/service/aftersale/AfterSaleServiceImpl.java:64`（:108-490） | `T/dal/dataobject/aftersale/AfterSaleDO.java:23` | `T/dal/mysql/aftersale/AfterSaleMapper.java:15-53` → trade_after_sale |
| 售后日志 | 随 get-detail 返回（`AfterSaleController.java:90`） | `T/controller/app/aftersale/AppAfterSaleLogController.java:30`（只读） | `@AfterSaleLog` 切面 `T/framework/aftersale/core/aop/AfterSaleLogAspect.java:67-89` → `T/service/aftersale/AfterSaleLogServiceImpl.java:26-29` | `AfterSaleLogDO.java:16` | `AfterSaleLogMapper.java:13-17` → trade_after_sale_log |
| 分销用户 | `T/controller/admin/brokerage/BrokerageUserController.java:37`：create :54、update-bind-user :61、clear-bind-user :69、update-brokerage-enable :77 | `T/controller/app/brokerage/AppBrokerageUserController.java:42`：get :58、bind :70 | `T/service/brokerage/BrokerageUserServiceImpl.java`（:62-327） | `T/dal/dataobject/brokerage/BrokerageUserDO.java:16` | `T/dal/mysql/brokerage/BrokerageUserMapper.java:48-177` → trade_brokerage_user |
| 佣金记录 | `BrokerageRecordController.java:33`（只读） | `AppBrokerageRecordController.java:30`（只读） | `T/service/brokerage/BrokerageRecordServiceImpl.java:51`（:77-320）；由支付后钩子与提现写入（`T/service/order/handler/TradeBrokerageOrderHandler.java:117`） | `BrokerageRecordDO.java:18` | `BrokerageRecordMapper.java:41-55` → trade_brokerage_record |
| 佣金提现 | `BrokerageWithdrawController.java:34`：approve :48、reject :57、update-transferred :88 | `T/controller/app/brokerage/AppBrokerageWithdrawController.java:35` | `T/service/brokerage/BrokerageWithdrawServiceImpl.java`（:82-204） | `BrokerageWithdrawDO.java:18` | `BrokerageWithdrawMapper.java:26-41` → trade_brokerage_withdraw |
| 交易配置 | `T/controller/admin/config/TradeConfigController.java:23`：save :36、get :44 | `T/controller/app/config/AppTradeConfigController.java:26`：get :41 | `T/service/config/TradeConfigServiceImpl.java:21`（:27-42） | `T/dal/dataobject/config/TradeConfigDO.java:22` | `TradeConfigMapper.java:13`（无自定义方法）→ trade_config |
| 快递公司 | `T/controller/admin/delivery/DeliveryExpressController.java:30`（:40-80） | `T/controller/app/delivery/AppDeliverExpressController.java:25` | `T/service/delivery/DeliveryExpressServiceImpl.java`（:39-111，validateDeliveryExpress :88） | `DeliveryExpressDO.java:15` | `T/dal/mysql/delivery/DeliveryExpressMapper.java` → trade_delivery_express |
| 运费模板 | `DeliveryExpressTemplateController.java:25`（:35-85） | 无 | `DeliveryExpressTemplateServiceImpl.java:53-107` | `DeliveryExpressTemplateDO.java:15`、`...ChargeDO.java:18`、`...FreeDO.java:18` | 同目录 3 个 Mapper → trade_delivery_express_template / _charge / _free |
| 自提点 | `DeliveryPickUpStoreController.java:31`（:44-108，bind :108） | `T/controller/app/delivery/AppDeliverPickUpStoreController.java:27`（:41、:53） | `DeliveryPickUpStoreServiceImpl.java:42-100` | `DeliveryPickUpStoreDO.java:21` | `DeliveryPickUpStoreMapper.java` → trade_delivery_pick_up_store |

补充说明：

- 取消逻辑没有独立的 `TradeOrderCancelService`（模块文件清点无该类），位于 `TradeOrderUpdateServiceImpl`：cancelOrderByMember :567、cancelOrderBySystem :593、cancelOrder0 :642、cancelPaidOrder :989、cancelOrderByAfterSale :709。
- 跨模块入口：`TradeOrderApi`（`TE/api/order/TradeOrderApi.java`；实现 `T/api/order/TradeOrderApiImpl.java:21-43`，仅 getOrderList / getOrder / cancelPaidOrder）。
- 支付与退款回调不走 API，而是 pay 模块发 HTTP 到业务回调地址（`P/service/notify/PayNotifyServiceImpl.java:232-241`），落到上面两个 @PermitAll 接口。
- 定时任务（均 `@TenantJob`，按租户并行执行）：自动取消 `T/job/order/TradeOrderAutoCancelJob.java:22-25`、自动收货 `TradeOrderAutoReceiveJob.java:22-25`、自动评价 `TradeOrderAutoCommentJob.java:22-25`、佣金解冻 `T/job/brokerage/BrokerageRecordUnfreezeJob.java:23-26`。
- 消息队列：交易模块无 `mq/` 目录，全链路未见 MQ 收发（目录清点）。异步仅 `@Async`（发货订阅消息 :427、关闭支付单 :693）。
- 外部接口：微信小程序发货信息上传 / 订阅消息 / 收货确认（`TradeStatusSyncToWxaOrderHandler.java:47、:61、:95`，`TradeOrderUpdateServiceImpl.java:431`）；快递轨迹查询（快递100 / 快递鸟，`T/framework/delivery/core/client/impl/`）。
- 依赖的上游 API（只读参考）：PayOrderApi、PayRefundApi、PayTransferApi、PayWalletApi、ProductSkuApi、ProductSpuApi、ProductCommentApi、MemberUserApi、MemberPointApi、MemberLevelApi、MemberAddressApi、MemberConfigApi、CouponApi、DiscountActivityApi、RewardActivityApi、SeckillActivityApi、BargainActivityApi、BargainRecordApi、CombinationRecordApi、PointActivityApi、SocialClientApi、NotifyMessageSendApi（各 Service 的 @Resource 注入处）。

## 2. 数据对象与表

### 2.1 公共事实

- 交易模块全部 DO 继承 `BaseDO`（非 `TenantBaseDO`）：creator、create_time、updater、update_time、deleted（`FM/core/dataobject/BaseDO.java:29-54`）。
- 目标库每张交易表都有 `tenant_id BIGINT NOT NULL DEFAULT 0` 列（DDL:318、389、424、23、65、172、88、118、141、191），而 DO 无 tenantId 字段（见 §5.4）。
- 金额一律 `Integer`，单位「分」（`TradeOrderDO.java:156-190`）。布尔列为 `bit(1)`。
- 目标库现状（B09:23）：trade_order 30 行、trade_order_item 60 行、trade_cart 5 行、trade_config 1 行、trade_delivery_express 2 行，其余交易表 0 行。
- 自增游标：trade_order 70031、trade_order_item 71061、trade_cart 72006（B02:5415、5488、5233）。

### 2.2 trade_order（`TradeOrderDO.java`，59 列见 B02:5419-5477）

| 列 | 含义 / 取值 | 证据 |
| --- | --- | --- |
| `id` | 主键；支付单 `merchant_order_id` 即其字符串形式 | TradeOrderDO.java:49；TradeOrderConvert.java:109 |
| `no` | 订单流水号 varchar(64)，Redis 序号生成 | TradeOrderDO.java:55；TradeNoRedisDAO.java:34-42 |
| `type` | 订单类型 0 普通 / 1 秒杀 / 2 砍价 / 3 拼团 / 4 积分商城 | :61 |
| `terminal` | 终端 0 未知 / 10 小程序 / 11 公众号 / 20 H5 / 31 App | :67；`yudao-framework/yudao-common/src/main/java/cn/sailstack/framework/common/enums/TerminalEnum.java:18-22` |
| `user_id` / `user_ip` / `user_remark` / `remark` | 会员、下单 IP、买家备注、商家备注 | :73-81、:109 |
| `status` / `finish_time` / `cancel_time` / `cancel_type` / `comment_status` | 订单状态、完成时间（评价齐备时写，TradeOrderUpdateServiceImpl.java:950-951）、取消时间与类型、是否已评价（下单时为 NULL，全部评价后 true） | :87-116 |
| `brokerage_user_id` | 推广人（会员 id），下单时取分销用户的 bind_user_id | :123；TradeBrokerageOrderHandler.java:48-52 |
| `pay_order_id` / `pay_status` / `pay_time` / `pay_channel_code` | 支付单 id、是否已付、付款时间、渠道码（wx_lite、alipay_pc、mock、wallet 等） | :136-153；`P/enums/PayChannelEnum.java:20-36` |
| `product_count` | 购买数量合计 | :91 |
| `total_price` / `discount_price` / `delivery_price` / `adjust_price` / `pay_price` | 原价、优惠、运费、调价（正加负减）、应付 = 原价 − 券 − 积分 − 优惠 + 运费 + 调价 − VIP | :162-190 |
| `receiver_name` / `receiver_mobile` / `receiver_area_id` / `receiver_detail_address` | 收件快照：快递单取会员地址，自提单取请求参数 | :225-237；TradeOrderUpdateServiceImpl.java:225-231 |
| `delivery_type` / `logistics_id` / `logistics_no` / `delivery_time` / `receive_time` | 配送方式 1 快递 / 2 自提；物流公司 id（无需发货为 0）、单号（空串）、发货与收货时间 | :198-221；TradeOrderUpdateServiceImpl.java:396-404 |
| `pick_up_store_id` / `pick_up_verify_code` | 自提门店、8 位随机数字核销码 | :244-248；TradeOrderUpdateServiceImpl.java:232 |
| `refund_status` / `refund_price` | 退款状态 0 / 10 / 20、累计退款金额（不回写 pay_price） | :256-263 |
| `coupon_id` / `coupon_price` / `give_coupon_template_counts` / `give_coupon_ids` | 使用的券、券减免、支付后应赠券（JSON，模板 id → 数量）、实赠券 id 列表 | :269-315 |
| `use_point` / `point_price` / `give_point` / `refund_point` | 使用积分、积分抵扣金额、赠送积分、已退还积分（下单不赋值，见 §5.2） | :279-293 |
| `vip_price` | 会员等级折扣金额 | :297 |
| `seckill_activity_id` / `bargain_activity_id` / `bargain_record_id` / `combination_activity_id` / `combination_head_id` / `combination_record_id` / `point_activity_id` | 活动 id 列，普通订单为 NULL | :322-361 |

### 2.3 trade_order_item（`TradeOrderItemDO.java`，29 列见 B02:5492-5520）

- 关联：user_id、order_id、cart_id（:36-48）。
- 商品快照：spu_id、spu_name、sku_id、properties、pic_url、count（:56-83）；comment_status（:90）。
- 金额：price（单价）、discount_price、delivery_price、adjust_price、pay_price = price × count − coupon − point − discount + delivery + adjust − vip（:100-128）。
- 营销：coupon_price、point_price、use_point、give_point、vip_price（:137-159）。
- 售后：after_sale_id（当前关联的售后单）、after_sale_status（:168-174）。

### 2.4 trade_order_log / trade_after_sale_log

- 订单日志（`TradeOrderLogDO.java:31-79`）：user_id、user_type（0 系统、1 会员、2 管理员）、order_id、before_status、after_status、operate_type、content（varchar(8192)）。
- 售后日志（`AfterSaleLogDO.java:29-69`）：结构同上，关联列为 after_sale_id。

### 2.5 trade_cart（`CartDO.java:25-55`）

user_id、spu_id、sku_id、count、selected。

### 2.6 trade_after_sale 全部列（`AfterSaleDO.java:31-197`，35 列见 B02:5068-5102）

| 列 | 含义 | 证据 |
| --- | --- | --- |
| `id` / `no` | 售后单主键 / 单号（"r" + 时间 + Redis 序号） | :31-37；TradeNoRedisDAO.java:23 |
| `status` / `way` / `type` | 售后状态、方式 10 仅退款 / 20 退货退款、类型 10 售中 / 20 售后 | :43-55 |
| `user_id` | 申请会员 | :61 |
| `apply_reason` / `apply_description` / `apply_pic_urls` | 申请原因（文本，取自 trade_config 的原因列表）、补充描述、凭证图（JSON 数组） | :68-79 |
| `order_id` / `order_no` / `order_item_id` | 关联订单、订单流水号冗余、订单项 | :87-99 |
| `spu_id` / `spu_name` / `sku_id` / `properties` / `pic_url` / `count` | 商品快照（取自订单项）与退货数量 | :106-136 |
| `audit_time` / `audit_user_id` / `audit_reason` | 审批时间、审批管理员、审批备注（拒绝时填写） | :143-155 |
| `refund_price` / `pay_refund_id` / `refund_time` | 退款金额、支付退款单 id、退款时间 | :161-171 |
| `logistics_id` / `logistics_no` / `delivery_time` / `receive_time` / `receive_reason` | 退货物流公司、退货单号、退货时间、商家收货时间、拒收原因 | :179-197 |

### 2.7 trade_brokerage_*

- trade_brokerage_user（`BrokerageUserDO.java:26-61`）：`id` = 会员 id（主键）、bind_user_id（推广员，会员 id）、bind_user_time、brokerage_enabled、brokerage_time、brokerage_price（可用佣金，分）、frozen_price（冻结佣金，分）。
- trade_brokerage_record（`BrokerageRecordDO.java:28-95`）：user_id（获得佣金的推广员）、biz_id（订单佣金为订单项 id 字符串，提现类为提现单 id）、biz_type 1 订单 / 2 提现 / 3 提现驳回、title、description、price、total_price、status 0 待结算 / 1 已结算 / 2 已取消、frozen_days、unfreeze_time、source_user_level（1 / 2 级）、source_user_id（下单会员）。biz_id 取值见 `TradeOrderConvert.java:267`、`BrokerageWithdrawServiceImpl.java:201`。
- trade_brokerage_withdraw（`BrokerageWithdrawDO.java:31-128`，列注释见 B02:5200-5219）：user_id、price、fee_price、total_price、type（1 钱包 … 6 支付宝余额）、user_name、user_account、qr_code_url、bank_name、bank_address、status、audit_reason、audit_time、remark、pay_transfer_id、transfer_channel_code、transfer_time、transfer_error_msg。

### 2.8 trade_config 与配送

- trade_config（`TradeConfigDO.java:36-116`，单行）：after_sale_refund_reasons、after_sale_return_reasons、delivery_express_free_enabled / delivery_express_free_price、delivery_pick_up_enabled、brokerage_enabled、brokerage_enabled_condition、brokerage_bind_mode、brokerage_poster_urls、brokerage_first_percent、brokerage_second_percent、brokerage_withdraw_min_price、brokerage_withdraw_fee_percent、brokerage_frozen_days、brokerage_withdraw_types。
- 快递公司（`DeliveryExpressDO.java:24-51`）：code、name、logo、sort、status。
- 运费模板（`DeliveryExpressTemplateDO.java:24-41`、`...ChargeDO.java:27-65`、`...FreeDO.java:27-55`）：模板 name / charge_mode / sort；收费 template_id / area_ids / charge_mode / start_count / start_price / extra_count / extra_price；包邮 template_id / area_ids / free_price / free_count。
- 自提点（`DeliveryPickUpStoreDO.java:29-96`）：name、introduction、phone、area_id、detail_address、logo、opening_time、closing_time、latitude、longitude、verify_user_ids、status。

### 2.9 JSON 列与 TypeHandler

| 表.列 | 列类型 | TypeHandler | 证据 |
| --- | --- | --- | --- |
| trade_order.give_coupon_template_counts | json | JacksonTypeHandler（`Map<Long, Integer>`） | TradeOrderDO.java:307-308；B02:5464 |
| trade_order.give_coupon_ids | varchar(1000) | LongListTypeHandler | TradeOrderDO.java:314-315；B02:5465 |
| trade_order_item.properties | json | JacksonTypeHandler（`List<Property>`：propertyId、propertyName、valueId、valueName） | TradeOrderItemDO.java:74-75、:179-206；B02:5500 |
| trade_after_sale.apply_pic_urls / properties | json | JacksonTypeHandler | AfterSaleDO.java:78-79、:125-126；B02:5077、5084 |
| trade_config.after_sale_refund_reasons / after_sale_return_reasons / brokerage_poster_urls | json | JacksonTypeHandler | TradeConfigDO.java:43-49、:88-89 |
| trade_config.brokerage_withdraw_types | varchar(32) | IntegerListTypeHandler | TradeConfigDO.java:115-116；B02:5277 |
| 运费模板 charge / free 的 area_ids | 未核对 | IntegerListTypeHandler | DeliveryExpressTemplateChargeDO.java:39-40、DeliveryExpressTemplateFreeDO.java:40-41 |
| 自提点 verify_user_ids | 未核对 | LongListTypeHandler | DeliveryPickUpStoreDO.java:88-89 |

含 JSON 列的表均声明 `autoResultMap = true`（`TradeOrderDO.java:30` 等）。导入时 JSON 列必须写成合法 JSON（Jackson 形态），LongList / IntegerList 形态为逗号分隔字符串。

## 3. 业务状态及枚举

### 3.1 订单状态 `TradeOrderStatusEnum`（`TE/enums/order/TradeOrderStatusEnum.java:20-24`）

| 状态 | 含义 | 进入（谁 / 事件） | 退出 |
| --- | --- | --- | --- |
| 0 UNPAID | 待支付 | 会员下单（TradeOrderUpdateServiceImpl.java:214） | 支付成功 → 10（:313-318）；会员取消 → 40（:590）；超时取消 Job → 40（:633） |
| 10 UNDELIVERED | 待发货 | 支付成功（:313-318）；积分商城 0 元单下单即进入（TradePointOrderHandler.java:52-53） | 快递发货 → 20（:404-408）；自提核销 → 30（:531-535）；拼团关闭取消 → 40（:1011）；售后全退取消 → 40（:715-717） |
| 20 DELIVERED | 已发货 | 管理员发货（:404-408）；已发货状态可再次发货以修改物流（:453-456） | 会员收货 / 自动收货 Job → 30（:486、:520）；售后全退取消 → 40 |
| 30 COMPLETED | 已完成 | 收货（:531-535） | 仅售后全退取消 → 40（:709-721） |
| 40 CANCELED | 已取消（终态） | cancelOrder0（:644-646，cancel_type 为 10 / 30 / 40）；售后全退（:715-717，cancel_type 20） | 仅可被会员删除（逻辑删除，:734-738） |

辅助判断：havePaid = 状态属于 {10, 20, 30}，haveDelivered = {20, 30}（TradeOrderStatusEnum.java:101-114），用于售后可申请性（AfterSaleServiceImpl.java:152、:157）。

### 3.2 支付与退款状态

- 支付单 `PayOrderStatusEnum`：0 WAITING、10 SUCCESS、20 REFUND、30 CLOSED（`P/enums/order/PayOrderStatusEnum.java:19-22`）。
- 订单侧 `pay_status` 仅置 true（TradeOrderUpdateServiceImpl.java:314、TradePointOrderHandler.java:53），`pay_channel_code` 取自支付单渠道（:315）。
- 退款单 `PayRefundStatusEnum`：0 WAITING、10 SUCCESS、20 FAILURE（`P/enums/refund/PayRefundStatusEnum.java:17-19`）。
- 订单退款状态 `TradeOrderRefundStatusEnum`：0 未退款、10 部分退款、20 全部退款（`TE/enums/order/TradeOrderRefundStatusEnum.java:18-20`）。
  - 进入 0：下单（TradeOrderUpdateServiceImpl.java:215、:222）。
  - 进入 10 / 20：售后退款成功时按「是否所有订单项均售后成功」判定，并累加 refund_price、refund_point（:882-889）。
  - 无回退路径；拼团关闭的整单退款不更新该状态（cancelPaidOrder :989-1021、updatePaidOrderRefunded :1024-1032 仅校验）。
- 订单项售后状态 `TradeOrderItemAfterSaleStatusEnum`：0 未售后、10 售后中、20 售后成功（`TradeOrderItemAfterSaleStatusEnum.java:19-21`）。
  - 0 → 10：申请售后（AfterSaleServiceImpl.java:185）。
  - 10 → 20：退款成功（:415）。
  - 10 → 0：商家拒绝（:229）、商家拒收（:323）、会员取消售后（:484）。同一订单项历史上可出现多张售后单，但同一时刻至多一张处于进行中。

### 3.3 售后状态 `AfterSaleStatusEnum`（`TE/enums/aftersale/AfterSaleStatusEnum.java:26-54`）

| 状态 | 含义 | 进入 | 退出 |
| --- | --- | --- | --- |
| 10 APPLY | 申请中 | 会员申请（AfterSaleServiceImpl.java:176） | 仅退款且商家同意 → 40（:203-206）；退货退款且同意 → 20；商家拒绝 → 62（:220-223）；会员取消 → 61（:476-477） |
| 20 SELLER_AGREE | 卖家通过，待买家退货 | 商家同意退货退款（:203-206） | 买家填写退货物流 → 30（:271-274）；会员取消 → 61 |
| 30 BUYER_DELIVERY | 待卖家收货 | 买家退货（:271-274） | 商家确认收货 → 40（:291-292）；商家拒绝收货 → 63（:313-315）；会员取消 → 61 |
| 40 WAIT_REFUND | 等待退款 | 商家同意仅退款（:203-206）；商家确认收货（:291-292） | 退款金额为 0 直接 → 50（:357-361）；否则创建退款单、状态不变（:362-365），退款回调成功 → 50（:408-409），失败保持 40 仅记日志（:417-420） |
| 50 COMPLETE | 退款成功（终态） | 上述路径 | 无 |
| 61 BUYER_CANCEL / 62 SELLER_DISAGREE / 63 SELLER_REFUSE | 终态 | 上述路径 | 无 |

进行中状态集合 = {10, 20, 30, 40}（:64-69），用于「售后数量」统计（AfterSaleServiceImpl.java:489）。所有状态变更用 `updateByIdAndStatus`（AfterSaleMapper.java:37-40）做 CAS。

### 3.4 其它枚举

- 售后方式 `AfterSaleWayEnum`：10 仅退款、20 退货退款；售后类型 `AfterSaleTypeEnum`：10 售中退款、20 售后退款（订单已完成时为 20，AfterSaleServiceImpl.java:180-181）。
- 订单类型 `TradeOrderTypeEnum`：0 / 1 / 2 / 3 / 4（`TE/enums/order/TradeOrderTypeEnum.java:19-23`），由请求携带的活动 id 推断（`T/service/price/calculator/TradePriceCalculatorHelper.java:84-98`）。
- 取消类型 `TradeOrderCancelTypeEnum`：10 超时未支付、20 退款关闭、30 买家取消、40 拼团关闭（`TE/enums/order/TradeOrderCancelTypeEnum.java:18-21`）。
- 配送方式 `DeliveryTypeEnum`：1 快递发货、2 用户自提（`TE/enums/delivery/DeliveryTypeEnum.java:18-19`）；计费方式 `DeliveryExpressChargeModeEnum`：1 按件、2 按重量、3 按体积（`.../DeliveryExpressChargeModeEnum.java:19-21`）。
- 终端 `TerminalEnum`：0 / 10 / 11 / 20 / 31；用户类型 `UserTypeEnum`：1 会员、2 管理员（`yudao-framework/yudao-common/src/main/java/cn/sailstack/framework/common/enums/UserTypeEnum.java:16-17`）；日志系统用户 0（TradeOrderLogDO.java:31、:35）。
- 分销枚举（均在 `TE/enums/brokerage/`）：
  - 佣金记录状态：0 待结算 / 1 已结算 / 2 已取消（`BrokerageRecordStatusEnum.java:18-20`）。
  - 业务类型：1 获得推广佣金 / 2 提现申请 / 3 提现驳回（`BrokerageRecordBizTypeEnum.java:18-20`）。
  - 提现状态：0 审核中 / 10 审核通过 / 11 提现成功 / 20 审核不通过 / 21 提现失败（`BrokerageWithdrawStatusEnum.java:18-22`）。
  - 提现类型 1 至 6（`BrokerageWithdrawTypeEnum.java:19-24`）；绑定模式 1 首次 / 2 注册 / 3 覆盖（`BrokerageBindModeEnum.java:21-29`）；分佣模式 1 人人分销 / 2 指定分销（`BrokerageEnabledConditionEnum.java:21-25`）。
- 分销状态流转：
  - 支付成功生成记录：冻结天数 > 0 时为 0 待结算并增加冻结佣金，否则直接增加可用佣金（`T/service/brokerage/BrokerageRecordServiceImpl.java:166-206`）。
  - 解冻 Job 把待结算且到期的记录转为 1 并划转可用佣金（:241-255）。
  - 订单或订单项取消 → 2 并扣回（:111-131）。
  - 提现：创建即 0 审核中并扣减余额、写一条提现记录（`BrokerageWithdrawServiceImpl.java:194-203`）→ 审核通过 10、驳回 20（:100-127）；非 API 渠道通过后直接置 11（:126-127），API 渠道的转账结果由 update-transferred 回调更新（`BrokerageWithdrawController.java:88`，实现未展开）。
- 操作类型：订单日志 14 种（`TradeOrderOperateTypeEnum.java:16-30`，42 预留）；售后日志 10 种（`AfterSaleOperateTypeEnum.java:16-25`）。
- 字典类型常量：`brokerage_record_status`、`brokerage_withdraw_type`、`brokerage_withdraw_status`（`TE/enums/DictTypeConstants.java:10-13`）；支付渠道名走字典 `CHANNEL_CODE`（TradeOrderConvert.java:184）。售后原因不是字典，而是 trade_config 的两个 JSON 列（TradeConfigDO.java:43-49）。

## 4. 业务流程与副作用（迁移重点）

### 4.1 下单 `createOrder`（TradeOrderUpdateServiceImpl.java:186-207）

- 事务与锁：方法级事务（:187），下单全链路在同一事务；下单本身无显式锁，并发依赖后续支付回调的状态 CAS。
- 价格计算（:191，calculatePrice :174-184，TradePriceServiceImpl.java:61-78）：
  - 读 trade_cart（CartMapper.java:50-54），经 ProductSkuApi / ProductSpuApi 读商品并校验库存（TradePriceServiceImpl.java:63-65、:93-94）。
  - 按 `@Order` 顺序执行计算器（TradePriceCalculator.java:16-36），分销不参与价格计算（calculator 目录仅 10 个实现，无分销计算器）。
  - 8 活动价：秒杀（TradeSeckillActivityPriceCalculator.java:36-57）、砍价（TradeBargainActivityPriceCalculator.java:30-54）、拼团（TradeCombinationActivityPriceCalculator.java:29-52）、积分商城（TradePointActivityPriceCalculator.java:42-81）；互斥、限单商品，优惠记入订单项 discount_price。
  - 10 限时折扣与会员等级折扣：二选一取优惠大者（TradeDiscountActivityPriceCalculator.java:62-96），仅普通订单。
  - 20 满减送：折扣、包邮、赠积分、赠券模板（TradeRewardActivityPriceCalculator.java:56-116），仅普通订单。
  - 30 优惠券：按订单项分摊（TradeCouponPriceCalculator.java:43-92），仅普通订单。
  - 40 积分抵扣：按会员配置折算并分摊（TradePointUsePriceCalculator.java:41-83），禁止 0 元购（:100-102）。
  - 50 运费：全场包邮 → 活动包邮 → 运费模板计费（TradeDeliveryPriceCalculator.java:55-199、:227-237）。
  - 999 赠送积分：按应付金额计算（TradePointGiveCalculator.java:33-60）。
  - 非积分订单应付 ≤ 0 抛异常（TradePriceServiceImpl.java:72-76）。
- 构建订单（:209-235）：生成订单号，状态 0，退款状态 0，调价 0，pay_status false，退款金额 0，自提单生成核销码；订单项 after_sale_status = 0、comment_status = false（TradeOrderConvert.java:78-87）。
- 扣库存等前置处理 `beforeOrderCreate`（:197）：
  - 扣 SKU 库存（TradeProductSkuOrderHandler.java:27-28）。
  - 扣秒杀 / 砍价 / 积分商城活动库存（TradeSeckillOrderHandler.java:34-35、TradeBargainOrderHandler.java:37-38、TradePointOrderHandler.java:48-49）。
  - 校验拼团（TradeCombinationOrderHandler.java:53-60）、回填推广人（TradeBrokerageOrderHandler.java:48-52）。
  - 积分商城 0 元单直接置为待发货（TradePointOrderHandler.java:52-53）。
- 落库（:200-202）：insert trade_order，批量 insert trade_order_item。
- 后置处理 `afterCreateTradeOrder`（:251-272）：
  - 用券（TradeCouponOrderHandler.java:41-42）、扣积分（TradeMemberPointOrderHandler.java:38）、回写砍价记录订单号（TradeBargainOrderHandler.java:50）。
  - 删购物车（:256-260，逻辑删除）。
  - 应付 > 0 时创建支付单并回写 pay_order_id（:264-266、:274-283；`P/service/order/PayOrderServiceImpl.java:126-149`）。
  - 写订单日志（:269）。
- 埋点统计、消息通知：下单链路均无调用（:186-272）。站内信仅在发货后触发且实现内直接返回（TradeMessageServiceImpl.java:28-30）。微信小程序同步仅在发货 / 收货后（TradeStatusSyncToWxaOrderHandler.java:40-69）。

### 4.2 支付回调

- 路径：渠道 → pay 模块 → 通知任务 HTTP 调用业务回调地址（`P/service/notify/PayNotifyServiceImpl.java:232-241`；地址取 pay_app.order_notify_url，实际值未确认）→ `POST /app-api/trade/order/update-paid`（AppTradeOrderController.java:81-88）→ `updateOrderPaid`（TradeOrderUpdateServiceImpl.java:285-327）。
- 幂等：重复回调且支付单 id 相同直接返回（:292-297）。
- 校验：订单待支付、支付单 id 一致（:303-307）、支付单成功、金额等于 pay_price、merchant_order_id 等于订单 id（:352-379）。
- 写入：CAS 更新 0 → 10 并写 pay_status / pay_time / pay_channel_code（:313-318）。
- 后置 `afterPayOrder`（:322）：赠券并回写 give_coupon_ids（TradeCouponOrderHandler.java:46-58，失败仅记日志）、赠积分与经验（TradeMemberPointOrderHandler.java:44-49）、创建拼团记录并回写订单拼团字段（TradeCombinationOrderHandler.java:74-80）、生成分销记录（TradeBrokerageOrderHandler.java:57-61）。
- 拉取式补偿 `syncOrderPayStatusQuietly`（:329-343），由订单详情 `sync=true` 触发（AppTradeOrderController.java:104-106）。

### 4.3 发货与自提核销

- 快递发货 `deliveryOrder`（TradeOrderUpdateServiceImpl.java:381-425）：事务（:382）；校验待发货或已发货、退款状态为 0、配送方式为快递、拼团已成功（:451-466、:388-390）。
- 写入：CAS 更新为 20 并写物流公司、单号、发货时间（:393-408）；写日志；站内信（已短路）；`@Async` 发微信订阅消息（:427-440）；`afterDeliveryOrder` 上传微信发货信息（TradeStatusSyncToWxaOrderHandler.java:40-47，仅 wx_lite 渠道且开关开启，YAML:396）。
- 无部分发货模型：B 只有订单级单一 logistics_id / logistics_no / delivery_time，无发货记录表（B02 交易表清单 :5062-5553 无此类表）；多包裹、分批发货只能保留最后一次物流信息。
- 自提核销 `pickUpOrder`（:833-858）：校验自提单、待发货、拼团成功、操作人属于门店核销员工，然后直接走收货。

### 4.4 收货、完成、评价

- 收货 `receiveOrder0`（:528-542）：会员收货（:478-486）或自动收货 Job（发货超过收货过期时间，YAML:394 为 14d；:489-509）→ CAS 更新为 30 并写 receive_time → `afterReceiveOrder`（微信收货确认与自提单发货信息上传）。
- 评价 `createOrderItemCommentByMember`（:923-955）：要求订单已完成且未评价；经 ProductCommentApi 创建评价，订单项 comment_status 置 true；全部订单项评价后订单 comment_status 置 true 并写 finish_time（:948-953）。
- 自动评价 Job（:958-978、:1053-1079）：已完成、comment_status = 0 且收货超过评论过期时间（YAML:395 为 7d）的订单，逐项创建 5 分空评价并把订单置为已评价。

### 4.5 取消

- 会员取消 `cancelOrderByMember`（:567-590）：仅待支付，且支付单已成功时拒绝（回调延迟保护）。
- 超时取消 Job `cancelOrderBySystem`（:593-633）：查询状态 0 且 create_time 早于「当前时间 − 支付过期时间」的全部订单（TradeOrderMapper.java:90-94；YAML:393 为 2h），支付单已成功的跳过。
- `cancelOrder0`（:642-659）：CAS 更新为 40 并写 cancel_type、cancel_time → `afterCancelOrder`（:653）→ 写日志 → 事务提交后异步关闭支付单（:669-698）。`afterCancelOrder` 包含：释放库存（仅未售后的订单项，TradeProductSkuOrderHandler.java:31-38）、退券并收回赠券（TradeCouponOrderHandler.java:62-73）、返积分且已支付的再扣回赠送积分与经验（TradeMemberPointOrderHandler.java:52-76）、恢复活动库存、取消分销记录（TradeBrokerageOrderHandler.java:64-79）。
- 拼团关闭的已支付取消 `cancelPaidOrder`（:989-1021）：仅 cancel_type = 40；取消订单后以 `merchant_refund_id = "order-" + 订单 id` 创建真实退款单（:1013-1021）；回调 `updatePaidOrderRefunded`（:1024-1032）仅校验，不更新订单退款状态。

### 4.6 售后

- 申请 `createAfterSale`（AfterSaleServiceImpl.java:108-116）：校验订单项未处于售后中（:133）、退款金额不超过订单项应付（:137）、订单未取消且已支付（:148-153）、退货退款需已发货（:156-158）、拼团不在进行中（:161-165）；生成售后单、状态 10（:171-190）；订单项 0 → 10（CAS，TradeOrderUpdateServiceImpl.java:863-906）。
- 同意 / 拒绝（:194-229）、买家退货（:257-281）、商家收货 / 拒收（:284-323）、会员取消（:461-485）：流转见 §3.3；拒绝、拒收、取消都把订单项恢复为 0，允许再次申请。
- 发起退款 `refundAfterSale`（:346-369）：退款金额为 0 直接完成；否则调用 `PayRefundApi.createRefund`（`P/service/refund/PayRefundServiceImpl.java:124-152`）——该调用不加入调用方事务、加 Redis 锁、立即调用支付渠道，并回写 pay_refund_id（AfterSaleServiceImpl.java:377-380）。
- 退款回调 `updateAfterSaleRefunded`（:386-420）：校验售后单待退款、退款单 id 一致、退款单结果与金额、merchant_refund_id 等于售后单 id（:396-399、:431-457）。
- 退款成功后：售后单 50 → 订单项 10 → 20 → `updateOrderItemWhenAfterSaleSuccess`（TradeOrderUpdateServiceImpl.java:870-891）：回加库存（TradeProductSkuOrderHandler.java:41-43）、退抵扣积分、扣回赠送积分与经验（TradeMemberPointOrderHandler.java:80-89）、取消该订单项的分销记录（TradeBrokerageOrderHandler.java:82-87）、更新订单 refund_status / refund_price / refund_point；全部订单项售后成功则订单置 40、cancel_type 20 并再次执行 `afterCancelOrder`（:709-721）。退款失败仅记日志。

### 4.7 分销记录

- 支付成功后，按订单逐项生成一级、二级推广员佣金记录（TradeBrokerageOrderHandler.java:103-117；BrokerageRecordServiceImpl.java:77-106）。
- 金额：佣金基数取订单项 pay_price，商品独立分销时取 SKU 固定佣金 × 数量，否则按 trade_config 比例向下取整（:144-153、TradeOrderConvert.java:265-276）。
- 冻结天数 > 0 时记录为待结算并增加冻结佣金（:166-206）；解冻 Job（:211-255）把到期记录转为已结算并划转可用佣金。
- 分销未启用时直接返回不记录（:81-84；目标库当前 trade_config.brokerage_enabled = 0，B09:94）。

### 4.8 导入历史订单时绝对不能触发的副作用

| # | 副作用 | 触发位置 |
| --- | --- | --- |
| 1 | 下单全链路（重算价格、扣 SKU 与活动库存、用券、扣积分、建支付单、删购物车） | TradeOrderUpdateServiceImpl.java:186-283 |
| 2 | 支付成功后置处理（赠券、赠积分与经验、拼团记录、分销记录） | TradeOrderUpdateServiceImpl.java:285-327 及各 Handler 的 afterPayOrder |
| 3 | 支付单创建 / 调价 / 关闭（写 pay_order、触发通知任务） | TradeOrderUpdateServiceImpl.java:274-283、:790、:693-698；`P/api/order/PayOrderApi.java:22-45` |
| 4 | 发起退款（真实调用支付渠道退款） | AfterSaleServiceImpl.java:372-380；TradeOrderUpdateServiceImpl.java:1013-1021 |
| 5 | 任意取消（释放库存、退券、返积分、扣经验、取消分销、关闭支付单） | TradeOrderUpdateServiceImpl.java:542-721 |
| 6 | 订单项售后成功处理（回加库存、积分与经验回滚、取消分销、更新订单退款状态） | TradeOrderUpdateServiceImpl.java:870-891 |
| 7 | 创建评价或自动好评（写 product_comment） | TradeOrderUpdateServiceImpl.java:923-955、:1053-1079 |
| 8 | 分销记录新增、取消、解冻（改动推广员余额） | BrokerageRecordServiceImpl.java:77-255 |
| 9 | 提现审核（真实转账或钱包入账） | BrokerageWithdrawServiceImpl.java:82-162 |
| 10 | 微信接口调用（发货信息上传、订阅消息、收货确认） | TradeStatusSyncToWxaOrderHandler.java:47、:61、:95；TradeOrderUpdateServiceImpl.java:431 |
| 11 | 快递轨迹外部查询（快递100 / 快递鸟） | TradeOrderQueryServiceImpl.java:219-222 |
| 12 | 定时任务命中导入数据：自动取消（状态 0 且创建早于 2h）、自动收货（状态 20）、自动评价（状态 30 且未评价）、佣金解冻 | TradeOrderMapper.java:90-108；BrokerageRecordMapper.java:41-45 |
| 13 | 购物车惰性删除（SPU 不存在即删） | CartServiceImpl.java:164-172 |

第 12 项在导入「之后」同样成立：只要历史订单以非终态进入目标库，下一次 Job 执行就会对其执行取消 / 收货 / 评价。安装脚本中这 4 个任务的 Cron 为每分钟、状态值为 2，即暂停（`script/sql/ruoyi-vue-pro.sql:407-410`；`yudao-module-infra/src/main/java/cn/sailstack/module/infra/enums/job/JobStatusEnum.java:27-31`）；生产 infra_job 中的实际启停未确认。

## 5. 写入约束

### 5.1 数据库层必填与默认值

- trade_order / trade_order_item / trade_after_sale / trade_order_log / trade_after_sale_log / trade_cart：除 `id`、`tenant_id`、`create_time`、`update_time`、`deleted` 外，所有业务列均可空且无默认值（DDL:317-375、388-416、22-56、423-436、64-77、171-182）。数据库不会拦截「缺金额、缺状态」的行，完整性只能靠导入程序自检。
- trade_brokerage_record：user_id、biz_id、biz_type、title、description、price、total_price、status、frozen_days 为 NOT NULL，多数带默认值（DDL:89-97）。
- trade_brokerage_withdraw：user_id、price、fee_price、total_price、type、status 为 NOT NULL（DDL:142-152）；trade_brokerage_user：brokerage_enabled 默认 b'1'、frozen_price 默认 0（DDL:121-124）。
- 所有交易表索引均以 tenant_id 为首列且全部是普通索引（DDL:377-379、417-418、57-58、183-184）。B02 的索引表把交易表索引的「唯一」列统一写成「是」（B02:5481-5483），与 DDL 及 B02 概览「主键以外唯一索引仅 13 个且不含交易表」（B02:18）矛盾，应以 DDL 为准，属文档疑点。
- 字符长度：no varchar(64)、logistics_no varchar(255)、pick_up_verify_code varchar(16)、receiver_detail_address varchar(250)、give_coupon_ids varchar(1000)、日志 content varchar(8192)、spu_name varchar(255)（B02:5421-5477、5533-5541）。

### 5.2 代码假定的非空（数据库可空但代码会直接拆箱）

| 字段 | 代码假设 | 证据 |
| --- | --- | --- |
| trade_order.pay_status | 直接按 boolean 判断（调价、已付取消、积分与分销钩子） | TradeOrderUpdateServiceImpl.java:760、:1002；TradeMemberPointOrderHandler.java:66；TradeBrokerageOrderHandler.java:67 |
| trade_order.refund_price | 直接参与加法与比较 | TradeOrderUpdateServiceImpl.java:712、:882；TradeMemberPointOrderHandler.java:74 |
| trade_order.refund_point | 售后成功时 `order.getRefundPoint() + item.getUsePoint()`；下单链路从不赋值该列 | TradeOrderUpdateServiceImpl.java:883、:889 |
| trade_order.comment_status | 评价前要求等于 FALSE；自动评价按 = 0 查询 | TradeOrderUpdateServiceImpl.java:940、:949；TradeOrderMapper.java:102-108 |
| trade_order_item.after_sale_status / use_point / give_point | 售后 CAS 以旧状态为条件；积分回滚直接求和 | TradeOrderItemMapper.java:21-25；TradeMemberPointOrderHandler.java:61、:70 |
| trade_order_item.after_sale_id 指向的售后单及其 refund_price | 订单项售后成功时按 after_sale_id 取售后单的退款金额 | TradeMemberPointOrderHandler.java:87-88 |

静态推断（未运行验证）：`refund_point` 为 NULL 时售后成功路径会在 TradeOrderUpdateServiceImpl.java:883 抛空指针；B 原生下单同样不写该列，因此这是 B 代码的潜在缺陷（仅记录，不在本次修改范围）。对迁移的含义：历史订单导入时应把 pay_status、refund_price、refund_point、comment_status 等统一写成非空确定值，而不是照搬源系统的空值。

### 5.3 代码假定的唯一性（数据库无唯一索引）

| 假定 | 校验位置 | 不满足时的后果 |
| --- | --- | --- |
| 订单号 `trade_order.no` 唯一 | 代码无任何唯一性校验，仅分页模糊查询（TradeOrderMapper.java:33）；售后单 order_no 冗余该值（AfterSaleServiceImpl.java:179） | 无运行时错误，但单号重复会造成对账与检索歧义 |
| `pay_order.merchant_order_id = trade_order.id`（字符串），同一支付应用内唯一 | 生成 TradeOrderConvert.java:109；回调解析 AppTradeOrderController.java:85；二次校验 TradeOrderUpdateServiceImpl.java:373；支付单先查后插 `P/service/order/PayOrderServiceImpl.java:131-137` | 重复时支付单被复用，可能把付款记到另一张订单 |
| `pay_refund.merchant_refund_id`（售后 = 售后单 id；整单 = "order-" + 订单 id）在同一支付应用内唯一 | AfterSaleConvert.java:43；TradeOrderUpdateServiceImpl.java:1020；回调分流 AfterSaleController.java:143-150；`P/service/refund/PayRefundServiceImpl.java:139` | 退款单被复用或回调落到错误售后单 |
| `trade_order.pick_up_verify_code` 唯一 | 按核销码 selectOne（TradeOrderMapper.java:128-130），生成时仅取 8 位随机数、不查重（TradeOrderUpdateServiceImpl.java:232） | 重复时 selectOne 抛多结果异常 |
| 同一订单项同一时刻至多一张进行中售后 | 申请校验 AfterSaleServiceImpl.java:133 + 订单项状态 CAS（TradeOrderItemMapper.java:21-25，失败抛 ORDER_ITEM_UPDATE_AFTER_SALE_STATUS_FAIL，TradeOrderUpdateServiceImpl.java:904-906） | 并发下后到者被拒；历史数据违反时订单项 after_sale_id 只能指向其中一张 |
| `(tenant_id, user_id, sku_id)` 在 trade_cart 唯一 | selectByUserIdAndSkuId 用 selectOne（CartMapper.java:19-21） | 重复时加购抛多结果异常 |
| trade_brokerage_user 每会员一行 | 主键即会员 id（BrokerageUserDO.java:26-32），创建前查重 BrokerageUserServiceImpl.java:216-218 | 主键冲突 |
| trade_config 仅一行 | 取列表第一条（TradeConfigServiceImpl.java:39-42） | 多行时行为未定义 |

不假定唯一的：`trade_after_sale.no`（Redis 序号，代码无精确查找）；`trade_brokerage_record (biz_type, biz_id)`（取消时按列表处理，一订单项可对应一、二级两条，BrokerageRecordMapper.java:53-55）。

### 5.4 单号、金额、主键、租户、审计

- 单号生成：`前缀 + yyyyMMddHHmmss + Redis 自增序号`，订单前缀 "o"、售后前缀 "r"，键为 `trade_no:` 加前缀与分钟，过期 1 分钟（TradeNoRedisDAO.java:21-42；`T/dal/redis/RedisKeyConstants.java:16`）。序号每分钟重新计数，唯一性依赖「分钟 + 序号」组合。历史单号可原样保存在 varchar(64) 中。
- 金额：整数「分」；订单应付公式见 TradeOrderDO.java:180-190，订单项应付见 TradeOrderItemDO.java:117-128；源系统若以「元」小数存储须换算，舍入规则需在导入前确认。
- 主键：`id-type: NONE`（YAML:82）→ IdTypeEnvironmentPostProcessor 按 MySQL 设为自增（FM/config/IdTypeEnvironmentPostProcessor.java:52-58）；TradeOrderDO、TradeOrderItemDO 的 id 未标 @TableId（TradeOrderDO.java:49、TradeOrderItemDO.java:30），其余 DO 标注 @TableId。预设主键能否保留取决于 MyBatis-Plus 在自增模式下的插入 SQL 与是否批量（批量走 `Db.saveBatch`，FM/core/mapper/BaseMapperX.java:458-465），未确认，需在隔离环境实测。
- 租户：
  - 多租户开启（YAML:362-363）、ignore-tables 为空（YAML:375）、交易模块无 @TenantIgnore（grep 无命中）、DO 不继承 TenantBaseDO。
  - 因此 `computeIgnoreTable` 对交易表返回 false，即所有交易表 SQL 都追加租户条件（FT/core/db/TenantDatabaseInterceptor.java:40-81）；拦截器注册于 FT/config/YudaoTenantAutoConfiguration.java:76-78。
  - 租户编号取自上下文，缺失即抛异常（FT/core/context/TenantContextHolder.java:37-41）；Job 按租户逐个执行（FT/core/job/TenantJobAspect.java:32-55）。
  - 静态推断（未运行验证）：经 Mapper 写入时 tenant_id 由拦截器按当前租户补齐，导入必须运行在目标租户上下文；受控 SQL 必须显式写 tenant_id（目标库现有交易与支付数据为租户 1，B09:35），否则落默认值 0 而不可见。
- 审计字段：create_time / update_time / creator / updater 为空时由 DefaultDBFieldHandler 填充，creator 取登录用户 id 字符串，无登录上下文则为空（FM/core/handler/DefaultDBFieldHandler.java:22-46）；库默认 CURRENT_TIMESTAMP（DDL:372-375）。`deleted` 为 @TableLogic，deleteById 为逻辑删除（BaseDO.java:53-54；TradeOrderUpdateServiceImpl.java:738）。导入时应写入源系统的创建 / 更新时间与操作人映射，而不是当前时间。

### 5.5 pay_order_id 与 pay_order.merchant_order_id 的对应

- trade_order.pay_order_id = pay_order.id（TradeOrderUpdateServiceImpl.java:281-282）；pay_order.merchant_order_id = String.valueOf(trade_order.id)（TradeOrderConvert.java:109）。
- 一张订单只对应一个支付单：下单时创建一次，同一 merchantOrderId 再创建时返回已有单（PayOrderServiceImpl.java:131-137）。
- 金额一致性：pay_order.price 必须等于 trade_order.pay_price（回调校验 TradeOrderUpdateServiceImpl.java:367-371），调价时同步更新支付单价格（:790）。
- pay_order 写入所需非空列：app_id、merchant_order_id、subject、body、notify_url、status、user_ip、expire_time（B02:2798-2812）。
- 疑点：B09:92 称目标库现有数据「pay_order.merchant_order_id = trade_order.no」，与上述代码不一致。未确认：可能是既有 30 行数据并非经 createOrder 链路产生，或 B09 表述有误；需在后续阶段用只读查询核实后，再决定历史支付单 merchant_order_id 的取值。

## 6. 历史数据导入方式建议

原则：历史数据只能「按目标模型直写」，不能走任何业务动作入口（§4.8）；导入程序需自带唯一性预检、金额勾稽与租户上下文。以下均为分析与建议，不含代码。

| 数据 | 建议方式 | 要点 |
| --- | --- | --- |
| 历史订单 + 订单项 | 专用导入服务（在目标租户上下文内直接调用 Mapper 写 DO，不经过 TradeOrderUpdateService 与任何 Handler）；或等价的受控 SQL | 金额按列换算为「分」后原样写入，保持应付公式成立（B09:88-89 的勾稽口径）；收货信息写 receiver_* 四列，receiver_area_id 须是 B 的地区编号，无法映射时置空并在备注说明；商品快照写 spu_name、pic_url、properties（JSON）、price，spu_id / sku_id 用映射后的目标 id；订单号原样写 `no`；仅终态（30、40）或明确要在 B 继续履约的订单才导入 |
| 订单日志 | 受控 SQL 或导入服务 | 一行一条；operate_type 取最接近的枚举或固定用会员下单，content 写明「历史迁移」；before / after_status 按映射写；user_type 1（会员）或 0（系统） |
| 售后单 + 售后日志 | 导入服务 | 已完成售后：status 50，订单项 after_sale_status 20 + after_sale_id，订单 refund_status 10 / 20 + refund_price；已拒绝 / 取消：61 / 62 / 63，订单项保持 0；进行中售后建议切换前在 A 办结，无法办结的也不要以「待退款 40」导入（管理员点「确认退款」会真实发起渠道退款），应导入为终态并在 audit_reason 说明 |
| 购物车 | 可选；导入服务或受控 SQL | 先按 (user_id, sku_id) 去重；仅迁移能映射到 B 有效 SPU / SKU 的行，否则会被惰性删除（CartServiceImpl.java:164-172）；价值低，可不迁 |
| 分销关系 | 导入服务直写 Mapper | trade_brokerage_user 一人一行（id = 会员 id）、bind_user_id 取映射后的推广员；余额与记录一起迁：已在 A 结算的佣金记录导入为 1，未结算的导入为 0 会被解冻 Job 划转，需同步修正 unfreeze_time 或直接置 1；提现单只迁终态（11 / 20 / 21），审核中的不迁 |
| 发货记录 | 合并进订单列 | B 无发货记录表，只能写 logistics_id（按 B 快递公司 code 映射）、logistics_no、delivery_time；多包裹记录写入订单日志 content |

补充建议：

- 部分支付 / 订金分期：B 模型一张订单只有一个 pay_order_id，且回调要求支付单金额等于订单应付（TradeOrderUpdateServiceImpl.java:367-371），trade_order 无订金、分期、尾款相关列，B 中没有等价表达。可选方案：(a) 已付清的按整单已支付导入；(b) 未付清的不迁，留在 A 收款完成或关闭后再处理；(c) 在 B 扩展订金模型——属新需求，需单独立项与 ADR，不建议在迁移期做。推荐 (b) 为主、(a) 为辅。
- 已退款历史订单：全额退款 → status 40、cancel_type 20、refund_status 20、refund_price = 实付；部分退款 → 保持原状态（10 / 20 / 30）、refund_status 10、refund_price = 已退合计，对应订单项 after_sale_status 20。若同时迁移支付数据，pay_order.status 置 20（REFUND）并写 refund_price；pay_refund 行如需迁移，merchant_refund_id 必须等于对应售后单 id 或 "order-" + 订单 id，且金额与售后单一致。
- 售后中的历史订单：B 的售后操作全部围绕 B 的支付单退款，在 A 侧已发生的退款无法在 B 重放。建议切换前在 A 把进行中的售后办结，B 只接收终态。
- 支付单是否随订单迁移（历史订单 pay_order_id 留空还是构造 pay_order 行）需与支付模块分析共同决定：留空时代码多数路径可容忍（自动取消 :626、同步 :331 均先判空），但 pay_channel_code = wx_lite 的历史订单在自动收货时会对空支付单取值（TradeStatusSyncToWxaOrderHandler.java:56-58），因此历史订单不应处于会被 Job 命中的状态。
- 导入前后控制项：导入期间确认 4 个交易 Job 在生产 infra_job 中为暂停；导入完成后这些订单应全部为终态且 comment_status = 1、pick_up_verify_code 置空，避免被 Job、核销或惰性逻辑命中。
- 主键策略：建议保留 A 的订单 id 作为 B 的 trade_order.id（支付单与售后单均以订单 id 作为业务关联键），但需先确认自增模式下预设主键的生效方式（§5.4），并把目标库自增游标抬高到安全值。

## 7. 源码依据索引

| 结论 | 证据（路径:行号） |
| --- | --- |
| 订单写服务、事务与日志注解 | T/service/order/TradeOrderUpdateServiceImpl.java:186-207 |
| 订单号为 Redis 序号 | T/dal/redis/no/TradeNoRedisDAO.java:21-42 |
| 支付单 merchant_order_id = 订单 id | T/convert/order/TradeOrderConvert.java:103-117 |
| 支付回调校验与状态 CAS | T/service/order/TradeOrderUpdateServiceImpl.java:285-379 |
| 回调入口（@PermitAll） | T/controller/app/order/AppTradeOrderController.java:81-88；T/controller/admin/aftersale/AfterSaleController.java:138-153 |
| 支付模块回调组装 | P/service/notify/PayNotifyServiceImpl.java:232-241 |
| 支付单先查后插 | P/service/order/PayOrderServiceImpl.java:126-149 |
| 退款不加入调用方事务并调渠道 | P/service/refund/PayRefundServiceImpl.java:124-152 |
| 状态 CAS（按 id + 旧状态） | T/dal/mysql/order/TradeOrderMapper.java:22-25；T/dal/mysql/aftersale/AfterSaleMapper.java:37-40 |
| 订单项售后状态 CAS | T/dal/mysql/order/TradeOrderItemMapper.java:21-25 |
| 售后「同一订单项仅一单」 | T/service/aftersale/AfterSaleServiceImpl.java:133 |
| 售后成功回写订单与订单项 | T/service/order/TradeOrderUpdateServiceImpl.java:870-891 |
| Job 查询条件与过期时间配置 | T/dal/mysql/order/TradeOrderMapper.java:90-108；T/dal/mysql/brokerage/BrokerageRecordMapper.java:41-45；YAML:391-396 |
| 钩子：库存 / 券 / 积分 / 分销 | T/service/order/handler/TradeProductSkuOrderHandler.java:26-43；TradeCouponOrderHandler.java:35-73；TradeMemberPointOrderHandler.java:35-89；TradeBrokerageOrderHandler.java:47-117 |
| 分销记录生成与解冻 | T/service/brokerage/BrokerageRecordServiceImpl.java:77-255 |
| 购物车惰性删除与唯一假定 | T/service/cart/CartServiceImpl.java:164-172；T/dal/mysql/cart/CartMapper.java:19-21 |
| 计算器顺序 | T/service/price/calculator/TradePriceCalculator.java:16-36 |
| 审计字段填充 | FM/core/dataobject/BaseDO.java:29-54；FM/core/handler/DefaultDBFieldHandler.java:22-46 |
| 主键策略 | YAML:82；FM/config/IdTypeEnvironmentPostProcessor.java:52-58；FM/core/mapper/BaseMapperX.java:458-465 |
| 租户拦截 | YAML:362-375；FT/core/db/TenantDatabaseInterceptor.java:40-81；FT/config/YudaoTenantAutoConfiguration.java:76-78 |
| 交易表 DDL（NOT NULL 与索引） | DDL:22-56、89-97、142-152、317-379、388-438 |
| 目标库列结构与索引 | B02:5062-5551；B02:2790-2904 |
| 目标库数据概况 | B09:23、:35、:88-94 |
| Job 注册（每分钟，暂停） | script/sql/ruoyi-vue-pro.sql:407-410 |

未确认清单：

- pay_app.order_notify_url / refund_notify_url 的实际值（数据库内容）。
- 生产 infra_job 中 4 个交易任务的实际启停状态。
- B09:92（merchant_order_id = 订单号）与代码（= 订单 id）的矛盾。
- 自增模式下预设主键能否保留（单条与批量）。
- 日志切面（@AfterReturning）相对事务的执行顺序，即日志是否随业务回滚。
- 运费模板 area_ids、自提点 verify_user_ids 的列类型（未读取 B02 对应片段）。
- yudao-module-statistics 对历史订单的统计口径（仅确认存在按支付时间聚合的统计 Mapper，未深入）。
