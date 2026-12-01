# 阶段 0：仓库现状审计报告（会员权益分销奖金系统）

> 文档版本：V1.2（2026-12-01）
> 审计范围：`/Users/sailstack/Developer/personal/qdp-pro`（分支 `main`，HEAD `972e8c0a`）
> 审计性质：**只读**。本轮未修改任何业务代码、未执行任何 DDL、未连接数据库、未运行构建与测试。
> 需求基线：`docs/会员权益分销奖金需求文档.docx`（V1.7）+ `docs/AI可执行研发计划.md`（V1.7）
> 关联交付物：`docs/architecture-proposal.md`、`docs/business-open-questions.md`

**路径缩写**：`TRADE` = `yudao-module-mall/yudao-module-trade/src/main/java/cn/sailstack/module/trade`；`TRADE_API` = `yudao-module-mall/yudao-module-trade-api/src/main/java/cn/sailstack/module/trade`；`MEMBER` = `yudao-module-member/src/main/java/cn/sailstack/module/member`；`PRODUCT` = `yudao-module-mall/yudao-module-product/src/main/java/cn/sailstack/module/product`；`PAY` = `yudao-module-pay/src/main/java/cn/sailstack/module/pay`；`FW` = `yudao-framework`；`RES` = `yudao-server/src/main/resources`；`SQL` = `script/sql`；`UI` = `yudao-ui`。

---

## 修订说明（V1.0 → V1.1）

V1.0（2026-12-01 03:53）由此前一次审计产出。V1.1 逐项对照代码复核后原地升级，主要变化：

1. **行号更正**：`receiveOrder0` 实为 `TRADE/service/order/TradeOrderUpdateServiceImpl.java:528`（V1.0 写 :525）；`afterReceiveOrder` 调用点为 `:542`（:541）；`cancelBrokerage` 方法体为 `:111-134`（:111-142）；支付幂等块为 `:292-307`。
2. **依赖模块名更正**：仓库中只有 trade 有独立 `-api` Maven 模块（`yudao-module-trade-api`，内含 `TradeOrderApi`、`TradeOrderRespDTO` 与全部 trade 枚举）；member / product / pay / system / infra **没有** `-api` 子模块，api 包位于模块内部。
3. **增量奖与旧分销的关系**由「方向相反」更正为「拓扑同构、约束不同」；在唯一推荐树下增量奖受益人天然唯一（§2.5）。
4. **补充**：订单/支付生命周期入口表（§2.3）、三个易错点、前端工程现状（§2.7）、租户 / Job / 可靠投递 / 幂等机制（§1.4）、DDL 管理流程与入库问题（§4.5）。
5. **数据口径更正**：「旧分销当前开启」只对 dev 库 dump 成立，安装脚本默认关闭；dev profile 不启用 Quartz，基线 `infra_job` 种子全部为停止状态。
6. **文档状态更正**：本文件与两份关联文档在 V1.1 写入前均为 git 未跟踪文件（V1.0 自述「工作区干净、仅新增文档」不准确）。
7. **用户决策记录（2026-12-01）**：① 三份文档原地升级；② 新建顶层模块 `yudao-module-bonus`；③ 前端范围 = 后端 + vue3 管理后台 + uniapp（移动端仅「我的奖金 / 团队」），承诺书 / 培训 / 考试流程本期不做。
8. **数据来源声明**：V1.0 的「实测」值来自对 dev 库的只读查询；V1.1 未连库，行数以 `SQL/qdp-pro_2026-11-30.sql`（2026-11-30 23:41 的 dev 库 dump）核对，结果一致。
9. 需求基线核对：V1.7 需求文档与 V1.7 研发计划规则一致；计划 §10.1 提到的 `AI_IMPLEMENTATION_PLAN.md` 在仓库中不存在，实际文件名为 `docs/AI可执行研发计划.md`。
10. **V1.2（2026-12-01）**：BQ-06（精度与舍入）、BQ-11（多租户语义）已由用户确认关闭，阶段 1 门禁满足；本文件 §4.4、§6、§10 的相关表述已同步，决策记录见 `docs/business-open-questions.md`。

---

## 0. 一句话结论

仓库是**芋道 ruoyi-vue-pro 单体多模块**工程，已有**会员、商品、订单、支付、售后、钱包**完整链路，以及一套**芋道原生的两级分销（brokerage）**实现。
该分销实现与 V1.7 需求在**计奖基数（实付分 vs PV）、身份（人人分销 vs 礼包 + 资格）、关系（事后可改绑 vs 唯一且支付时锁定）、解冻（N 天定时 vs 整单完成）、冲正（覆盖式 vs 追加负数流水）**五个方面存在结构性冲突，且缺少 PV、身份事件、支付快照、增量奖、市场轮换、周结、风控审批等全部核心能力。

**结论：不改造旧分销，新建奖金域（`yudao-module-bonus`）；旧分销代码与表保留，用开关停用。**

---

## 1. 技术架构现状

### 1.1 工程形态

| 项 | 实测结果 | 证据 |
| --- | --- | --- |
| 构建形态 | 单体多模块 Maven（非微服务、无 Spring Cloud） | `pom.xml:10-38` |
| JDK / 框架 | Java 17 编译；Spring Boot 3.5.15；Dockerfile 运行时 `eclipse-temurin:21-jre` | `pom.xml:47,55`；`yudao-server/Dockerfile:3` |
| 版本号 | `revision = 2026.11-SNAPSHOT`（`AGENTS.md:9` 写 `2026.09-SNAPSHOT`，不符） | `pom.xml:45` |
| ORM | MyBatis-Plus 3.5.17；`BaseMapperX` 提供分页、行锁读（`selectOneForUpdate` 等） | `yudao-dependencies/pom.xml:26`；`FW/yudao-spring-boot-starter-mybatis/.../mapper/BaseMapperX.java:47` |
| 缓存 / 锁 | Redis + Redisson；Lock4j 2.2.7 已引入，业务代码 0 处使用 | `yudao-dependencies/pom.xml:28,33` |
| 定时任务 | Quartz `JobHandler`，全仓 28 个实现类 | `FW/yudao-spring-boot-starter-job/.../handler/JobHandler.java:17` |
| 消息 | mq starter 仅含 Redis 实现（可选依赖）；trade / member / pay 0 处使用 | `FW/yudao-spring-boot-starter-mq/src/main/resources/META-INF/spring/...imports:1-3` |
| 支付回调 | `pay_notify_task` 表 + `PayNotifyJob` 扫描 → HTTP 回调业务方 | `PAY/service/notify/PayNotifyServiceImpl.java:95-129` |
| 接口文档 | springdoc + Scalar（`/scalar`） | `RES/application.yaml:42-59` |
| 测试 | JUnit 5 + H2（`MODE=MySQL`）+ jedis-mock | `FW/yudao-spring-boot-starter-test/.../ut/BaseDbUnitTest.java:22-41` |
| CI | `.github/workflows/maven.yml`：仅 push `master` 触发，只打包不跑测试（当前分支为 `main`） | — |

### 1.2 已装配模块与前端工程

- `yudao-server/pom.xml:24-81` 引入：system、infra、member、pay、product、promotion、trade、statistics、ai1-springai、im。
- 根 `pom.xml:23-35` 注释停用、仓库无代码：crm、erp、iot、mes、wms、hrm、fms、pms、oa、bpm、report、mp。**因此没有审批流引擎。**
- 仅 trade 有独立 `yudao-module-trade-api`（`TradeOrderApi` + `TradeOrderRespDTO` + 枚举）；实现 `TradeOrderApiImpl` 在 trade 模块。
- 前端：`UI/yudao-ui-admin-vue3`（Vue 3.5 + Element Plus，pnpm）与 `UI/yudao-mall-uniapp`（uni-app Vue 3）。详见 §2.7。

### 1.3 关键架构约束（必须遵守）

1. **多租户默认开启**：`yudao.tenant.enable=true`（`RES/application.yaml:362-363`），`ignore-tables` 为空。未标 `@TenantIgnore` 的表全部自动追加 `tenant_id` 条件，DDL 亦全部含 `tenant_id`。→ 「全平台唯一」「平台业务周」在多租户下是按租户隔离还是全局，见 BQ-11。
2. **模块边界**：跨模块只能调 `XxxApi`，禁止注入他模块 Service / Mapper（`AGENTS.md` §3）。
3. **金额现状**：全库金额用 `INT` 存「分」，无 DECIMAL 金额列、无 PV 字段。`skills/design/db-designer.md:247` 规定 `DECIMAL(18,2)`，与仓库事实冲突。
4. **Api 门面能力有限**：`MemberUserApi` 仅 6 个只读方法（`MEMBER/api/user/MemberUserApi.java:26-71`）；`TradeOrderApi` 仅 `getOrder / getOrderList / cancelPaidOrder`（`TRADE_API/api/order/TradeOrderApi.java:21-38`），**无订单明细查询**；`PayWalletApi` 仅 `addWalletBalance / getOrCreateWallet`；`PayTransferApi` 仅 `createTransfer / getTransfer`。
5. **事件范式**：跨模块只用了进程内 Spring 事件，无持久化、无 MQ。trade、pay 没有任何事件。

### 1.4 关键机制

| 机制 | 现状 | 证据 |
| --- | --- | --- |
| 跨模块事件 | member 注册事务提交后 `publishEvent(MemberUserCreateMessage)`；promotion 以 `@EventListener + @Async` 消费（注意：`@EventListener` 不等待事务提交） | `MEMBER/service/user/MemberUserServiceImpl.java:140-148`；`MEMBER/mq/producer/user/MemberUserProducer.java:27-28`；`.../promotion/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-29` |
| 定时任务开关 | dev profile 排除 `QuartzAutoConfiguration`（本地不跑任何任务）；test / prod 启用（JDBC、集群） | `RES/application-dev.yaml:9`；`RES/application-test.yaml:36-61`；`RES/application-prod.yaml:33-58` |
| Job 种子状态 | 基线 `infra_job` 种子（含 `payNotifyJob`、`tradeOrderAuto*Job`、`brokerageRecordUnfreezeJob`）全部 `status=2`，即 `JobStatusEnum.STOP`；运行库实际状态未核实 | `SQL/ruoyi-vue-pro.sql:403-415`；`.../infra/enums/job/JobStatusEnum.java:31` |
| 可靠投递 | pay：事务内写 `pay_notify_task` → 提交后异步 HTTP 回调 → 失败按 `{15,15,30,180,1800,1800,1800,3600}` 秒重试，含首次最多 9 次 | `PAY/dal/dataobject/notify/PayNotifyTaskDO.java:33`；`PAY/service/notify/PayNotifyServiceImpl.java:95-129,270-299` |
| 事务后动作先例 | `TransactionSynchronizationManager.registerSynchronization(afterCommit)` + `getSelf()` 调 `@Async` 方法 | `TRADE/service/order/TradeOrderUpdateServiceImpl.java:669-700` |
| 幂等 | 应用层 CAS（`updateByIdAndStatus`）+ Redis 锁；member / pay / mall 建表脚本 **0 个唯一索引** | `TRADE/dal/mysql/order/TradeOrderMapper.java:22-25` |
| 操作日志 | mzt-biz-log `@LogRecord`（全仓仅 2 处使用）+ `OperateLogApi`；trade 自有 `@TradeOrderLog` | `FW/yudao-spring-boot-starter-security/.../LogRecordServiceImpl.java:31-48` |
| 数据权限 | starter 可用，但仅对 `AdminUserDO / DeptDO` 注册规则，mall / member 表未接入 | `.../system/framework/datapermission/config/DataPermissionConfiguration.java:21-24` |
| 测试规模 | 测试类：system 41、infra 0、member 10、pay 24、product 5、promotion 13、trade 19、statistics 0、im 22、ai1 108 | 各模块 `src/test/java` |
| 构建与测试 | `mvn package` 默认执行测试；surefire 无 `skipTests` 配置；CI 用 `-Dmaven.test.skip=true` | `pom.xml:50,77-81`；`.github/workflows/maven.yml:30` |

### 1.5 架构图（文字）

```
yudao-server（单体）
├─ system / infra        权限、菜单、字典、站内信、Job、配置、操作日志
├─ member                会员主档、等级（消费等级）、积分、签到；注册事件发布方
├─ pay                   支付、退款、转账、钱包；pay_notify_task 可靠回调
├─ mall
│   ├─ product           SPU / SKU（含旧分销固定佣金字段）
│   ├─ promotion         优惠券、秒杀、拼团、砍价、满减、积分商城
│   ├─ trade             订单、售后、配送、交易中心配置、旧分销（brokerage）
│   ├─ trade-api         TradeOrderApi + DTO + 枚举（唯一独立 -api 模块）
│   └─ statistics        交易 / 商品 / 会员统计
├─ im / ai1-springai     与本需求无关
└─ yudao-ui              admin-vue3（管理后台）、mall-uniapp（用户端）
```

---

## 2. 现有业务链路（已定位，含代码位置）

### 2.1 会员

| 能力 | 实现 | 位置 |
| --- | --- | --- |
| 注册（免费，手机 + 验证码） | `AppAuthController` / `MemberAuthServiceImpl.register` | `MEMBER/service/auth/MemberAuthServiceImpl.java:66-82` |
| 其它建号入口 | 短信登录即静默注册、社交登录、微信小程序登录 | 同文件 `:102-175`（`createUserIfAbsent`） |
| 注册入参 | `mobile / code / nickname / password`，**无推荐人 / 邀请码字段** | `MEMBER/controller/app/auth/vo/AppAuthRegisterReqVO.java:12-34` |
| 会员状态 | `status`，复用 `CommonStatusEnum`（0 开启 / 1 关闭）；**无注销功能**、无「失效 / 异常」状态 | `MEMBER/dal/dataobject/user/MemberUserDO.java:63`；`FW/yudao-common/.../enums/CommonStatusEnum.java:19-20` |
| 会员等级 | `member_level` 按经验值自动升级，是**消费等级**，不是分销身份 | `MEMBER/service/level/MemberLevelServiceImpl.java:270-292` |
| 推荐关系 | **不在 member 模块**，在 `trade_brokerage_user.bind_user_id` | 见 §2.5 |

- `member_user` 无 `referrer / inviter / parent` 任何字段（`SQL/member/2026_11_27-member-create_table.sql:197-229`）；`mobile` / `email` 在脚本中仅为普通索引 `idx_mobile / idx_email`，唯一性靠应用层校验。
- `AppMemberUserInfoRespVO.brokerageEnabled`（`:49-50`）无数据来源，恒为 null（死字段）。
- dump 行数：`member_user` 41，全部 `status=0`。

### 2.2 商品

- `ProductSpuDO.subCommissionType`（`PRODUCT/dal/dataobject/spu/ProductSpuDO.java:155`）：false = 走全局比例，true = 用 SKU 固定佣金。
- `ProductSkuDO.firstBrokeragePrice / secondBrokeragePrice`（`PRODUCT/dal/dataobject/sku/ProductSkuDO.java:83,87`）：一 / 二级固定佣金，单位分。
- **无 PV 字段、无「是否参与某类奖金」开关、无版本表、无「礼包」标识。**
- 配送方式仅 `EXPRESS(1) / PICK_UP(2)`（`TRADE_API/enums/delivery/DeliveryTypeEnum.java:18-19`）；发货时 `logisticsId=0` 表示「无需发货」（`TradeOrderUpdateServiceImpl.java:396-402`），但**没有虚拟商品 / 权益开通模型**。
- 价格计算器顺序：活动价（秒杀 / 砍价 / 拼团 / 积分）→ 折扣 → 满减 → 优惠券 → 积分抵扣 → 运费 → 积分赠送（`TRADE/service/price/calculator/TradePriceCalculator.java:16-36`）。旧分销基数 = 全部优惠之后的 `orderItem.payPrice`（`TRADE/convert/order/TradeOrderConvert.java:265-276`）。

### 2.3 订单状态机与生命周期入口

状态：`UNPAID(0) / UNDELIVERED(10) / DELIVERED(20) / COMPLETED(30) / CANCELED(40)`（`TRADE_API/enums/order/TradeOrderStatusEnum.java:20-24`）。退款状态 `NONE(0) / PART(10) / ALL(20)`；明细售后状态 `NONE(0) / APPLY(10) / SUCCESS(20)`。

入口均在 `TRADE/service/order/TradeOrderUpdateServiceImpl.java`：

| 动作 | 入口 | 要点 |
| --- | --- | --- |
| 下单 | `createOrder` `:189` | `beforeOrderCreate` `:197` 把买家上级写入 `trade_order.brokerage_user_id`；同事务创建支付单（`:274-283`） |
| 支付成功 | `updateOrderPaid` `:288` | 幂等 `:292-307`（订单已支付且支付单号相同 → 直接返回；不同 → 抛错）；校验支付单状态 / 金额 / 商户单号 `:352-379`；CAS 置待发货 `:313-318`；**`:322` 同事务同步**执行全部 `TradeOrderHandler.afterPayOrder` |
| 回调通道 | pay → HTTP `POST /app-api/trade/order/update-paid` | `TRADE/controller/app/order/AppTradeOrderController.java:81-88`（`@PermitAll`）；另有 `syncOrderPayStatusQuietly` `:330-343` 主动补偿 |
| 发货 | `deliveryOrder` `:384` | 仅快递类型；发货后 `afterDeliveryOrder` `:424` |
| 完成 | `receiveOrder0` `:528` | 入口：会员收货 `:481`、自提核销 `pickUpOrder` `:834`、自动收货 `receiveOrderBySystem` `:490/:519`；CAS 置 `COMPLETED` 并写 `receiveTime` `:531-532`；`afterReceiveOrder` `:542` **仅订单级** |
| 取消 | `cancelOrderByMember` `:570` / `cancelOrderBySystem` `:623` / `cancelOrder0` `:642` | 未支付订单；`afterCancelOrder` `:653`；提交后异步关支付单 `:669-700` |
| 已支付取消 | `cancelPaidOrder` `:991-1022` | 仅拼团关闭场景 |
| 售后成功 | `updateOrderItemWhenAfterSaleSuccess` `:872` | `afterCancelOrderItem` `:879` → 旧分销立即取消佣金；全退时 `cancelOrderByAfterSale` `:710-722` 可把 `COMPLETED` 回退为 `CANCELED` |
| 售后退款回调 | HTTP `POST /admin-api/trade/after-sale/update-refunded` | `TRADE/controller/admin/aftersale/AfterSaleController.java:138-153` |
| 评价 | `createOrderItemCommentByMember` `:926` | 全部明细评价后才写 `finishTime` `:951` |

`TradeOrderHandler` 共 9 个实现（`TRADE/service/order/handler/`）：Brokerage、MemberPoint、Coupon、ProductSku、Seckill、Bargain、Combination、Point、StatusSyncToWxa；均无 `@Order`，执行顺序未显式定义。

**三个易错点**

1. **订单完成时间不能用 `finishTime`**：它在全部明细评价后才写入（最长晚 7 天），必须用 `receive_time + status=30`。
2. **无明细级履约状态**：`trade_order_item` 只有 `afterSaleStatus / commentStatus`（`TRADE/dal/dataobject/order/TradeOrderItemDO.java:161-174`），需求「每条明细各自完成」在现有模型中无法表达（BQ-10）。
3. **完成后仍可售后**：已解冻 / 已结算奖金必须保留冲正路径（需求 §8.3 已覆盖）。

dump 行数：`trade_order` 243（status 30/40/10/0/20 分别为 27 / 137 / 72 / 6 / 1），`trade_order_item` 256（23 条有售后状态）。

### 2.4 支付

- 渠道回调 `PayNotifyController`（`PAY/controller/admin/notify/PayNotifyController.java:63-127`）→ `PayOrderServiceImpl.notifyOrder`（`:444-486`，CAS + 仅首次成功建通知任务）→ `PayNotifyServiceImpl` HTTP 回调业务方。
- 退款：`PayRefundServiceImpl.createRefund`（`:124-148`，`NOT_SUPPORTED` 事务）→ 同步或异步 `notifyRefund`（`:538-657`）→ 建通知任务回调 trade。
- 转账：`PayTransferApi.createTransfer` 明确**不加入调用方事务**（`PAY/api/transfer/PayTransferApi.java:15-19`）；旧分销提现即走此路径。
- 钱包：`PayWalletBizTypeEnum` = `RECHARGE / RECHARGE_REFUND / PAYMENT / PAYMENT_REFUND / UPDATE_BALANCE / TRANSFER`（`PAY/enums/wallet/PayWalletBizTypeEnum.java:18-23`）。钱包余额与旧分销佣金余额**互不相通**，唯一桥接是提现到钱包。
- 初始化脚本仅启用 `wallet` 渠道（`SQL/pay/2026_11_27-pay-init_data.sql:44-49`）；dev `pay.mock-enable=true`。

### 2.5 现有分销（旧实现，重点）

三张表 + 一套两级分佣逻辑：

| 表 | 关键字段 | dump 行数 |
| --- | --- | --- |
| `trade_brokerage_user` | `id`(= member_user.id)、`bind_user_id`(推广员)、`brokerage_enabled`、`brokerage_time`、`brokerage_price`(可用佣金，分)、`frozen_price`(冻结佣金，分) | 11 |
| `trade_brokerage_record` | `user_id`(受益人)、`biz_id`(= 订单项 id)、`biz_type`、`price`(分)、`status`(0 待结算 / 1 已结算 / 2 已取消)、`frozen_days`、`unfreeze_time`、`source_user_level`(1 / 2)、`source_user_id`(买家) | 41 |
| `trade_brokerage_withdraw` | 提现单 + 审核 + `pay_transfer_id` | 38 |

**逻辑链**（全部在 `yudao-module-mall/yudao-module-trade`）：

1. 下单前：`TradeBrokerageOrderHandler.beforeOrderCreate` `:48-54` 把买家上级写入 `trade_order.brokerage_user_id`。
2. 支付成功：`afterPayOrder` `:57-62` → `BrokerageRecordServiceImpl.addBrokerage` `:77-107`：一级 = 买家直接推荐人，二级 = 推荐人的推荐人（`:88-106`）。
3. 计算：基数 = 订单项实付金额（分）；优先 SKU 固定佣金，否则按 `trade_config.brokerage_first_percent / brokerage_second_percent` **向下取整**（`calculatePrice` `:144-154`；`FW/yudao-common/.../number/MoneyUtils.java:41-43`）。
4. 冻结：`unfreeze_time = now + brokerage_frozen_days`（`:171`），记录置 0，累加 `frozen_price`（`:203-207`）。
5. 解冻：`BrokerageRecordUnfreezeJob`（每分钟）→ `unfreezeRecord` `:211-256`：**只看时间**，不看订单完成 / 售后 / 风控。
6. 取消：售后成功即 `cancelBrokerage` `:111-134`：记录**直接改为已取消**，并立即反向调整余额；已结算时**允许扣成负数**（`TRADE/dal/mysql/brokerage/BrokerageUserMapper.java:64`）。
7. 提现：`BrokerageWithdrawServiceImpl`：申请 `:185-204` → 审核 `:82-116` → 转账 `:158` → 回调 `:237-274`。

**与增量奖的关系（更正 V1.0）**：旧「二级佣金」与需求的「老板增量佣金」**拓扑同构**，受益人都是买家的上上级；差异全部在约束：旧实现无条件获得、按全局比例、以实付为基数、无序号 / 资格 / 商品开关；新需求要求 ① 买家属于其直接推荐人的前两名有效直推 ② 上上级在支付时已是资格生效的老板 ③ 商品启用增量奖 ④ 固定 25%、以 PV 为基数 ⑤ 全平台一单一条。在**唯一推荐树**下，一笔订单的上上级至多一人，因此增量奖受益人天然唯一；计划 §6.3 的「多候选 → 异常诊断」只用于快照不全或人工改绑造成的歧义。

**关系可变性证据**：`BrokerageUserServiceImpl.updateBrokerageUserId` `:77-95` 允许后台清空 / 改绑；`bindBrokerageUser` `:181-210` 由 App 在登录 / 注册后调用；`isUserCanBind` `:289-308` 在 `REGISTER` 模式下以「注册后 30 秒内」判定新用户（`:321-324`）；`OVERRIDE` 模式每次覆盖。

**配置现状（两套口径，务必区分）**：

| 来源 | `brokerage_enabled` | 模式 | 一级 / 二级 | 冻结天数 |
| --- | --- | --- | --- | --- |
| dev 库 dump（`SQL/qdp-pro_2026-11-30.sql:18520-18522`，上游演示数据，id=2，2023 年创建） | **1（开启）** | `ALL`（人人分销）/ `ANYTIME` | 5% / 10% | 2 |
| 安装脚本（`SQL/mall/2026_11_27-mall-init_data.sql:30-33`） | 0（关闭） | 0 / 0 | 0 / 0 | 7 |

→ 「旧分销开启」只对 dump / dev 库成立；全新安装的库默认关闭。

### 2.6 可复用基础设施

| 设施 | 位置 | 用途 |
| --- | --- | --- |
| 支付 / 退款 / 转账 / 钱包 | `PAY/api/*` | 奖金发放、追回抵扣（钱包负数流水） |
| 权限 / 菜单 / 字典 / 站内信 | `yudao-module-system` 的 `@ss.hasPermission`、`NotifyMessageSendApi`、`DictDataApi` | 角色分级、审批通知 |
| 定时任务 / 配置 | `infra` 的 `JobHandler`、`ConfigApi` | 业务周、轮换、周结、对账 Job |
| 幂等注解 / 分布式锁 | `FW/yudao-spring-boot-starter-protection`（`@Idempotent`、Lock4j） | 接口幂等、Job 互斥 |
| 行锁读 | `BaseMapperX.selectOneForUpdate` | 账本并发控制 |
| Excel 导出 | `FW/yudao-spring-boot-starter-excel` | 结算明细导出 |
| 订单日志 | `@TradeOrderLog` + `TradeOrderLogService` | 订单侧操作留痕 |

### 2.7 前端工程现状

- **管理后台** `UI/yudao-ui-admin-vue3`：已有 `src/views/mall/trade/brokerage/{record,user,withdraw}`、`src/api/mall/trade/brokerage/*`、`src/views/member/user/detail/UserBrokerageList.vue`；`src/views/` 下另有 bpm / crm / erp / fms / hrm 等目录，**后端均无对应模块**（裁剪残留）。
- **用户端** `UI/yudao-mall-uniapp`：已有 `pages/commission/{index,goods,order,promoter,team,wallet,withdraw,commission-ranking}.vue` 与组件，经 `sheep/api/trade/brokerage.js`（12 个方法）调用 `/trade/brokerage-user/*` 等 12 个接口；推荐关系绑定在 `sheep/platform/share.js:171-197`，登录 / 注册后以分享串里的 `shareId` 调 `PUT /trade/brokerage-user/bind`（`:189`）。
- `UI/yudao-mall-uniapp/AGENTS.md` 是通用前端人设提示词，不是项目规范。

---

## 3. 已有 / 部分已有 / 缺失 / 冲突 矩阵

> 判定口径：以 V1.7 需求文档 §10 FR-01～FR-13 与计划 §1.1 为准。

| FR | 能力 | 现状 | 结论 | 可复用部分 |
| --- | --- | --- | --- | --- |
| FR-01 | 免费注册、会员ID、推荐关系、有效直推排序 | 注册有；推荐关系仅旧分销 `bind_user_id`，靠分享链事后绑定、后台可改绑；无「有效直推」判定与序号；注册 VO 无推荐人参数 | **部分已有** | 注册 / 登录 / 会员主档；需新增 `member_referral` |
| FR-02 | 分销资格（礼包 + 承诺书 + 培训 + 考试） | 仅 `brokerage_enabled` 布尔（人人分销或管理员开），无任何前置条件与流程 | **缺失** | 订单 / 支付链路 |
| FR-03 | 老板晋升、第三市场拓展状态 | 无 | **缺失** | — |
| FR-04 | 商品 PV / 参与开关 / 换算率版本 | 无 PV；仅 SKU 固定佣金（分）与 `trade_config` 单行全局比例，均无版本 | **缺失** | 商品主档 |
| FR-05 | 直推佣金 30% / 55% | 旧分销：直接推荐人按全局单一比例、以实付为基数 | **冲突** | 支付后钩子位置 |
| FR-06 | 团队分支 / 推荐路径 | 单层 `bind_user_id`，无路径表、无「市场」概念 | **缺失** | — |
| FR-07 | 市场周随机轮换 | 无 | **缺失** | Quartz + `infra_job` |
| FR-08 | 老板增量佣金 25%（直属市场边界、唯一归属） | 旧二级佣金拓扑同构但无序号 / 资格 / 商品约束（§2.5） | **冲突** | 计算位置参考 |
| FR-09 | 平级奖励 40% | 无 | **缺失** | — |
| FR-10 | 帮扶奖金 20% | 无 | **缺失** | — |
| FR-11 | 支付冻结 → 整单完成解冻 | 有冻结，但按支付后 N 天定时解冻，与订单完成无关 | **冲突** | — |
| FR-12 | 退款 / 拒付 / 人工冲正 + 审批 | 售后成功即覆盖式取消并反调余额（可为负）；无审批流 | **严重冲突** | 售后事件入口 |
| FR-13 | 周结批次 / 账本 / 导出 / 对账 | 余额字段即账本，无追加式流水、无批次 | **缺失** | Excel starter、`PayTransferApi` |

**统计**：13 项 FR 中 0 项可直接复用，4 项可复用骨架（FR-01 / 05 / 08 / 12），其余需新建。

**全仓关键词核实**（`*.java`）：PV、奖金、晋升、老板、平级、帮扶、轮换、承诺书、培训、考试、礼包、权益、冲正、风控、业务周、换算率、规则版本、快照 —— 均 **0 命中**（`bonus` 仅命中钱包充值赠送金额，`benefit` 仅命中评价字段，属同名误报）。

---

## 4. 数据库现状说明

### 4.1 规模

- `SQL/install/install-all.sql` 共 **187** 张建表：infra 11、system 32、yudao_demo 5、QRTZ 11、member 11、pay 14、product 10、promotion 23、trade 16、ai1 37、im 17。
- dev 库 dump **182** 张（少 5 张 `yudao_demo*`）。
- 各模块建表脚本：member 11、pay 14、product 9、promotion 23、trade 15、statistics 2、ai1 37、im 17。
- 测试 H2 建表：trade 8 张（含 `trade_brokerage_*` 三表，不含 `trade_config`）、member 7、pay 10、product 7、promotion 14。

### 4.2 约定

- 引擎 / 字符集：`InnoDB`、`utf8mb4_unicode_ci`；注释中文；无物理外键。
- 主键：`id BIGINT NOT NULL AUTO_INCREMENT`。
- **全部业务表含 `tenant_id BIGINT NOT NULL DEFAULT 0`**。
- 审计列：`creator / create_time / updater / update_time`；逻辑删除 `deleted BIT(1) NOT NULL DEFAULT b'0'`。
- 金额 / 价格 / 余额一律 `INT`（分）；布尔 `BIT(1)`；索引名 `idx_` + 列名（`tenant_id` 在首列但不进名字）。

### 4.3 与本需求直接相关的表

| 表 | dump 行数 | 与需求的关键差距 |
| --- | --- | --- |
| `member_user` | 41 | 无推荐人、无身份（分销员 / 老板）、无资格时间、无注销 / 异常标记 |
| `member_level` | 3 | 消费等级，**不是**分销身份，不可混用 |
| `product_spu` / `product_sku` | — | 无 PV、无奖金参与开关、无版本；仅旧分销固定佣金字段 |
| `trade_order` | 243 | 仅 `brokerage_user_id`；无奖金快照引用、无业务周 |
| `trade_order_item` | 256 | **无明细履约 / 交付状态**（只有 `after_sale_status`） |
| `trade_config` | 1 | 旧分销开关 / 比例 / 冻结天数，单行无版本 |
| `trade_brokerage_user` | 11 | 余额即账本（可覆盖） |
| `trade_brokerage_record` | 41 | 金额为分；无 PV、无幂等键；仅 3 个普通索引 `idx_user_id_biz_type_status / idx_biz_type_biz_id / idx_status_unfreeze_time`，**无唯一索引** |
| `trade_brokerage_withdraw` | 38 | 无审批流、无结算批次 |
| `pay_*` | — | 支付 / 退款 / 转账 / 钱包齐备（`pay_notify_task` 291 行），无「权益开通」 |

### 4.4 结构性问题

1. **无 PV 概念**：计奖基数全部是人民币分。
2. **精度方案已确认**（BQ-06，2026-12-01）：`INT` 分无法承载「PV 小数 × 比例 × 汇率」的中间精度 → 新表 PV `DECIMAL(18,4)`、金额 `DECIMAL(18,2)`、汇率 `DECIMAL(18,6)`，`HALF_UP`、每笔独立舍入、帮扶余数不分配（细则见 `docs/architecture-proposal.md` §4.11）。
3. **无唯一约束防重**：member / pay / mall 建表脚本 **0 个唯一索引**；dump 中 `member_user.idx_mobile` 为 UNIQUE，与脚本不一致。
4. **账本缺失**：`trade_brokerage_user.brokerage_price / frozen_price` 是可覆盖余额字段，无法回答「钱发生了什么」。
5. **无业务周 / 市场 / 结算 / 风险 / 审批实体**。

### 4.5 DDL 管理与入库（重要）

- **无 Flyway / Liquibase**，无增量迁移目录（全部 `pom.xml` 检索无命中）。
- `tools/sql-generator`：按 `spec/ddl.json`（人工覆盖层）+ DO / 测试 DDL 证据链生成 8 个建表脚本、初始化数据、测试数据，再拼成 `install-all.sql`；修改流程见 `tools/sql-generator/README.md:70-76`。该流程在 `AGENTS.md` / `CLAUDE.md` / `skills/` 中**零提及**。
- `skills/design/db-designer.md:59-98,377-383` 另定义了一套增量脚本约定（`{YYYY_MM_DD}-{表名}-{操作}.sql`，建表后只新增文件）；与生成器产出的「按模块合并文件」不一致，两套机制无文档统一。
- 规范与仓库事实的冲突：`db-designer.md` 要求金额 `DECIMAL(18,2)`、布尔 `TINYINT`、索引名 `idx_tenant_{col}`、唯一索引含 `deleted`；仓库实际为 `INT` 分、`BIT(1)`、`idx_{col}`、无唯一索引。
- **入库状态**：`.gitignore:85-86` 忽略 `tools/**`、`script/sql/**`，`git ls-files script tools` 仅 7 个文件（docker-compose 与 deploy.sh），**全部建表脚本、`install-all.sql`、基线、dump 均未入库**；`.gitignore:83-84` 的注释却写着「script/ 与 docs/ 纳入版本库」，自相矛盾。

### 4.6 环境与数据来源

- dev 库：`127.0.0.1:3306/qdp-pro`，账号 root、密码为明文字面量（`RES/application-dev.yaml:14-16`）；JDBC URL 带 `serverTimezone=Asia/Shanghai`。
- `docs/migration/` 记录一项进行中的「PHP 商城（A）→ 本仓库（B）」数据迁移工程：用户已确认 `qdp-pro` 即**生产目标库**（`风险及决策记录.md:11`），dev 账号全权限、`mock-enable: true`（R-013，`:22`），并约定对 `qdp-pro` 只读、不以它为数据源启动应用（D-007，`:46`）。**奖金系统的任何 DDL / 测试都不得触碰 `qdp-pro`。**
- dump 的 `trade_config` 为上游演示数据（§2.5）；库内业务数据的导入来源未找到记录。
- `yudao.pay.*`（回调地址，`@NotEmpty` 校验）仅 dev 配置；test / prod 能否启动未验证。

---

## 5. 需要新增 / 修改的模块

### 5.1 新增

| 模块 | 内容 | 理由 |
| --- | --- | --- |
| `yudao-module-bonus`（新顶层 Maven 模块，`cn.sailstack.module.bonus`，错误码段 `1_020_xxx_xxx`，全仓未占用） | 身份事件、PV 与规则版本、支付快照、四类奖金计算、只追加账本、业务周 / 轮换、周结、风控审批、后台与会员端 API | 奖金账务是独立限界上下文，横跨 member / product / trade / pay；塞进 trade 会让商城模块承担财务职责并与 trade 形成循环依赖 |

编译期依赖：`yudao-module-member`、`yudao-module-product`、`yudao-module-pay`、`yudao-module-trade-api`、system、infra；**不依赖** `yudao-module-trade`（订单事件经 trade-api 中的事件类传递）。表清单与数据模型见 `docs/architecture-proposal.md` §3。

### 5.2 修改（均为增量，最小侵入）

| 模块 | 改动 | 侵入度 |
| --- | --- | --- |
| `member` | 新表 `member_referral`（唯一推荐关系 + 有效标记）、`member_referral_path`（闭包表）；新增「首次绑定推荐人」App 接口与后台修正接口；新增 `MemberReferralApi` 只读门面。不改 4 个注册入口 | 中 |
| `yudao-module-trade-api` | 新增事件类（支付 / 完成 / 取消 / 售后）；`TradeOrderApi` 增加 `getOrderItemList` 与对账用只读查询（均为新增方法） | 低 |
| `yudao-module-trade` | `:288 / :528 / :642 / :872` 四处发布事件；`TradeBrokerageOrderHandler` 首行加旧分销开关（默认关）。**`trade_order_item` 本期不加列**（过渡口径见 BQ-10） | 中 |
| `system` | 菜单 / 权限点 / 字典 / 角色（运营、财务、风控、审批人） | 低 |
| `infra` | 新增 Job 登记（对账、业务周、轮换、结算、监控） | 低 |
| 根 `pom.xml`、`yudao-server/pom.xml`、`AGENTS.md`、`CLAUDE.md`、`docs/README.md` | 登记新模块 | 低 |
| `.gitignore` | 为 `script/sql/bonus/` 增加例外，使奖金域 SQL 入库 | 低（需确认） |
| 前端 | admin-vue3 新增 `src/views/bonus/*`、`src/api/bonus/*`；uniapp `pages/commission/*` 改接新接口、`share.js` 改调新绑定接口 | 中 |

### 5.3 不改

`pay`（复用支付 / 退款 / 转账 / 钱包）、`promotion`、`statistics`、`im`、`ai1-springai`；旧 `trade_brokerage_*` 三表保留只读。

---

## 6. 业务规则冲突清单（必须业务裁决，不得代码默认）

| 编号 | 冲突点 | 现状 | 需求 | 影响 |
| --- | --- | --- | --- | --- |
| C-01 | 计奖基数 | 订单项实付金额（分） | 单品 PV × 数量，再按锁定汇率折人民币 | P0 |
| C-02 | 分销资格 | 人人分销 / 管理员开 | 礼包 + 承诺书 + 培训 + 考试（本期流程裁剪，授予方式待定） | P0 |
| C-03 | 推荐关系 | 事后绑定、后台可改绑 | 唯一、支付时锁定、改绑须审批 | P0 |
| C-04 | 解冻 | 支付后 N 天自动解冻 | 全部明细完成 + 主单完成 + 无风险 | P0 |
| C-05 | 冲正 | 直接改状态 + 反调余额（可为负） | 审批后追加负数流水 + 审计 | P0 |
| C-06 | 双发风险 | 旧分销在 dev 库为开启状态 | 新旧不得同时计奖 | P0 |
| C-07 | 完成判定 | 无明细履约状态、无权益开通模型 | 每明细独立完成 | P0（过渡口径见 BQ-10） |
| C-08 | 多租户语义 | 租户开启，「全平台」范围不明 | 全平台唯一归属 | P0（BQ-11 已关闭：默认单租户、保留多租户开关，唯一索引带 `tenant_id`） |
| C-09 | 金额精度 | INT 分 | PV 小数、DECIMAL、明确舍入 | P0（BQ-06 已关闭，见 §4.4） |
| C-10 | 比例模型 | 一级 / 二级全局比例或 SKU 固定 | 30% / 55% / 25% / 40% / 20% | P0 |
| C-11 | 结算 | 无批次，余额可直接提现 | 周结批次、锁定、复核、导出 | P0 |
| C-12 | 幂等 | 应用层 CAS + 无唯一索引 | 数据库唯一约束 + 幂等键 | P0 |

---

## 7. 改造风险

| 编号 | 风险 | 等级 | 缓解 |
| --- | --- | --- | --- |
| R-01 | 旧分销在 dev 库开启，新逻辑上线会双发佣金 | 高 | 旧 handler 加开关且默认关；影子期并行比对；两套记录互不读取 |
| R-02 | 旧 `cancelBrokerage` 覆盖式冲正 | 高 | 新账本独立；旧表冻结只读；新代码不写旧表 |
| R-03 | 订单明细无完成状态，整单解冻依赖过渡口径 | 高 | 本期取 `status=30 + receive_time`；权益开通需新交付模型（BQ-10） |
| R-04 | 与进行中的数据迁移（`docs/migration`）同时改 `member_user` / `trade_order` | 中 | 排期串行；新字段用可空列；不触碰 `qdp-pro` |
| R-05 | 多租户语义未定，唯一索引可能建错 | 中 | BQ-11 先行确认；索引统一带 `tenant_id` |
| R-06 | 无审批流引擎 | 中 | 自建轻量 `bonus_approval`（申请 ≠ 审批），不引入 bpm |
| R-07 | 现有单测 `BrokerageRecordServiceImplTest` 依赖旧语义 | 低 | 旧逻辑保留则测试不动；新逻辑另建测试 |
| R-08 | `script/sql/**` 未入库，迁移脚本无法评审 / 回滚 | 中 | `.gitignore` 增加 `script/sql/bonus/` 例外 |
| R-09 | 金额从「分」改 DECIMAL 的跨模块 DTO 转换 | 中 | 新模块内部 DECIMAL；对接 pay 时精确转为分 |
| R-10 | 市场轮换随机性需可复现 | 中 | 保存随机种子 + 算法版本 + 候选池快照 |
| R-11 | dev 不启用 Quartz 且 `infra_job` 种子为停止状态，本地无法自动触发支付回调 / 自动收货 / 奖金 Job | 中 | 联调用 test profile 或独立本地配置；Job 种子脚本随奖金域 SQL 提供 |
| R-12 | dev 库即生产目标库（迁移文档 R-013 / D-007） | 高 | 绝不以 dev profile 连 `qdp-pro` 做验证；DDL 只在独立测试库执行并事先取得授权 |
| R-13 | 进程内 Spring 事件无持久化，进程崩溃会丢事件 | 中 | 快照 / 解冻均以唯一键幂等；对账 Job 定期扫「已支付无快照 / 已完成未解冻」补单 |
| R-14 | 旧分销前端页面与接口在切换期并存 | 中 | 新页面独立目录；旧入口随开关隐藏 |
| R-15 | 设计规范与仓库事实冲突（DECIMAL / TINYINT / 索引命名 / 唯一索引） | 低 | 新表以 `db-designer.md` 为准并在文档中声明；既有表不改 |

---

## 8. 测试与本地启动说明（现状）

```bash
# 构建（本地，JDK 17）
mvn clean package
# CI 构建（跳过测试）
mvn -B package -Dmaven.test.skip=true
# 单模块测试（H2，无需外部 DB）
mvn test -pl yudao-module-mall/yudao-module-trade -am
```

- 启动前需设置 `AGRI4J_MONITOR_USERNAME`、`AGRI4J_MONITOR_PASSWORD`（`RES/application.yaml:101-108` 无默认值）。
- dev profile **不启用 Quartz**：支付回调、自动收货、佣金解冻等 Job 不会自动执行；联调须用 test profile（`DB_PASSWORD` 等环境变量无默认值）。
- 单测基类：`BaseDbUnitTest`、`BaseDbAndRedisUnitTest`、`BaseRedisUnitTest`、`BaseMockitoUnitTest`；单测 DDL 在各模块 `src/test/resources/sql/create_tables.sql`，**新增表必须同步补 H2 DDL**。
- **本次未执行构建与测试**（阶段 0 不要求且未改代码），上述命令结果均为「未运行」。
- 既有 trade 分销测试：`BrokerageRecordServiceImplTest`（13 个用例，含 `testCancelBrokerage_settlementAllowNegative`）、`BrokerageUserServiceImplTest`、`BrokerageWithdrawServiceImplTest`、`BrokerageWithdrawServiceImplUnitTest`。

---

## 9. 附带发现（与本需求无关，建议另行处理）

- `RES/application.yaml:397-405` 快递 100 / 快递鸟的 key 与 `application-dev.yaml` 的数据库密码为明文字面量，违反「凭据走环境变量」规范。
- `yudao-server/Dockerfile:20`、`script/shell/deploy.sh:14`、docker-compose nginx 上游与两端 `.env` 均使用 48080，与实际端口 8800（dev / test）/ 18800（prod）不一致。
- docker-compose 挂载的 `sql/mysql/*` 路径不存在，注入的 `SPRING_DATASOURCE_DYNAMIC_*` 变量与应用读取的键不匹配。
- `docs/README.md:55-63` 的模块表数量已过期（写 pay 9 / mall 12，实际 14 / 49）；`CLAUDE.md` 同时出现「7 个模块」与「8 个模块」。
- `.gitignore:83-84` 注释与规则矛盾；`application.yaml:368,371` 的 ignore-urls 指向代码中不存在的 `enter-merchant` 等端点（残留配置）。
- 测试 DDL 残留：member 测试建表含 `member_brokerage_record`，promotion 含 `market_activity`，均无对应实体。

---

## 10. 阶段 0 验收自检

| 验收项 | 结果 | 证据 |
| --- | --- | --- |
| 不修改核心业务代码 | ✅ 通过 | 本轮仅写入 `docs/` 下三份文档 |
| 关键生命周期入口全部定位 | ✅ 通过 | §2.1–§2.5（下单 / 支付回调 / 发货 / 收货 / 取消 / 售后 / 提现 / 解冻） |
| 明确指出现有功能复用方案 | ✅ 通过 | §2.6、§3、§5 |
| 未知点有记录、不猜测 | ✅ 通过 | `docs/business-open-questions.md`（BQ-01～BQ-20） |
| 技术架构图 / 数据流图 | ✅ 通过 | §1.5；`docs/architecture-proposal.md` §1、§4 |
| 数据库现状说明 | ✅ 通过 | §4 |
| 测试和本地启动说明 | ✅ 通过 | §8 |
| 未连接数据库 / 未执行 DDL | ✅ 通过 | 全程只读；库内数据引自 dump |

**未验证清单（需在后续阶段或非只读条件下确认）**

1. 运行库 `qdp-pro` 当前表数与 `infra_job` 实际状态（V1.0 记 182 表、30+ 条 Job）。
2. dump 的来源实例（头部写 `MySQL 26.10.0`，迁移文档记 8.4.9）。
3. `member_user.mobile` 在运行库是否有 DB 级唯一约束。
4. `TradeOrderHandler` 的实际执行顺序（无 `@Order`，未运行验证）。
5. test / prod profile 在缺少 `yudao.pay.*` 时能否启动。
6. 现有测试是否全部通过：**阶段 1 期间已运行**（2026-12-01，排除 `yudao-server` 与 `ai1-springai`）。修复 H2 主键模式后（见 `docs/modules/bonus/pitfalls.md` §4）仍有 100 个既有失败，均与奖金系统无关：pay 45（Mockito 测试拿不到 Spring 上下文、并发断言不符）、im 39（`CaseInsensitiveResultMap` 结果映射缺失、`SpringUtils` 为空）、system 9、trade 4、product 3（`SpringUtils` 为空、OAuth2 回调 URL 编码断言）。ai1 与 server 的测试未运行。
7. `docs/migration` 所依赖的 `backend/`、`frontend/` 目录在当前 checkout 中不存在，迁移进度无法在本仓库核实。

**阶段 0 结论：审计完成。阶段 1 门禁（BQ-06、BQ-11）已于 2026-12-01 关闭并完成阶段 1 实现（见 `docs/modules/bonus/README.md`）；其余 P0 项按阶段分批关闭（门禁见 `docs/architecture-proposal.md` §6）。阶段 2 门禁为 BQ-02、BQ-17、BQ-20。**
