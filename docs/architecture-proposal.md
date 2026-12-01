# 会员权益分销奖金系统｜架构方案（阶段 0 提案）

> 文档版本：V1.3（2026-12-01）
> 前置：`docs/implementation-audit.md`（V1.2）
> 状态：**阶段 1 已实现**（模型、脚本、配置 API 与测试）；阶段 2 及之后为设计提案，细节待业务确认。数据库脚本只写未执行。
> 原则：沿用现有单体多模块架构与编码规范，不重建工程、不引入微服务、不引入新中间件。
> 路径缩写同 `docs/implementation-audit.md`。

---

## 修订说明（V1.2 → V1.3，阶段 1 实施后的偏差同步）

1. **阶段 1 建表 12 张，不是 13 张**：闭包表 `member_referral_path` 推迟到阶段 4——它只服务于市场子树业绩聚合，而市场定义是 BQ-18 待确认项。
2. **只追加范围修正**：只追加（禁止更新与删除）的是账本流水、订单快照及明细快照、身份事件、三个配置版本表、操作日志共 8 张；计算记录需要状态流转（冻结 → 已解冻 → 已结算），只有金额字段不可变。
3. **推荐关系修正模型**：`member_referral` 一人一行（唯一索引），以 `is_valid` 标记有效性与无效原因；后台修正走审批并在操作日志记录前后值。V1.1 写的「新增一行 + 旧行失效」与唯一索引冲突，已更正。
4. **索引命名**按 `skills/design/db-designer.md`：`uk_tenant_{列}` / `idx_tenant_{列}`（V1.1 的 `uk_member_id` 等为简写）；只追加表的唯一键不含 `deleted`。
5. **增量奖唯一**用「生成列 + 唯一索引」实现，MySQL 写 `STORED`，H2 测试脚本不写。
6. **模块依赖**：阶段 1 的 bonus 依赖 system、member、product；pay 与 `yudao-module-trade-api` 在阶段 3 引入。
7. **实现细节与踩坑**记录在 `docs/modules/bonus/`（README、api-config、data-model、code-patterns、pitfalls）。
8. **顺带修复**：`IdTypeEnvironmentPostProcessor` 把 H2 归入「序列主键」导致仓库所有向 H2 插数据的单测失败，已移除 H2（只影响单元测试）。

## 修订说明（V1.1 → V1.2）

1. **BQ-06 关闭**：精度与舍入规则定稿，新增 §4.11「精度与舍入规范」；§3 通用约定中的「待 BQ-06 定稿」移除。
2. **BQ-11 关闭**（默认单租户，保留多租户开关）：§3 通用约定新增「租户作用域」条款。
3. §6、§8 的阶段 1 门禁更新为「已满足」。

## 修订说明（V1.0 → V1.1）

1. **模块落位已由用户确认（2026-12-01）**：新建顶层 Maven 模块 `yudao-module-bonus`。
2. **依赖关系更正**：仓库中仅 trade 有独立 `-api` 模块（`yudao-module-trade-api`，含 `TradeOrderApi`）。bonus 编译期只依赖 `trade-api`，不依赖 `yudao-module-trade`；member / product / pay 没有独立 `-api` 模块，bonus 直接依赖这三个模块并只用其 `api` 包。V1.0 的「member-api / product-api」写法不符。
3. **表归属调整**：资格 / 晋升事件由 member 移入 bonus（它由订单事件与推荐数驱动，放 member 会造成 member → trade 依赖）；PV / 参与开关 / 汇率 / 规则版本全部归 bonus（V1.0 把 PV 放在 product，会使 product 模块新增表与接口）。member 只保留推荐关系。
4. **分阶段建表**：不再一次性建 20 张表，每个阶段只建本阶段所需表，以减少前期阻塞与返工。
5. **市场模型补「归属主体」维度**：轮换快照唯一键加入 `owner_id`（每位老板每周一份），见 BQ-18。
6. **增量奖唯一索引**改用可空生成列实现「仅增量奖全平台一单一条」（MySQL 无部分索引）。
7. **`trade_order_item` 本期不加列**：过渡口径取 `status=30 + receive_time`（BQ-10）。
8. **`bonus_withdraw` 纳入表清单**（V1.0 在 BQ-13 提到但未列入）。
9. 账本由「单余额」改为「冻结 / 可结算 / 已发放 / 待追回」四桶，派生奖与冲正路径更清晰。

---

## 1. 目标架构

### 1.1 整体形态

```
                       ┌─────────────────────────────┐
                       │        yudao-server         │  (单体启动)
                       └──────────────┬──────────────┘
        ┌───────────────┬─────────────┼──────────────┬─────────────────┐
        │               │             │              │                 │
   system/infra     member        product         trade             bonus
   (权限/任务/审计)  (会员/推荐关系)  (商品主档)     (订单/售后)       (奖金账务)  ★新增
        │               │             │              │                 │
        └───────api──────┴──────api────┴───────api────┴────────api──────┘
                    跨模块只允许走 api 包（AGENTS.md §3）
```

### 1.2 依赖方向（关键：禁止循环）

```
bonus ──编译期依赖──▶ yudao-module-member（MemberUserApi + 新增 MemberReferralApi）
                    ├▶ yudao-module-product（ProductSkuApi / ProductSpuApi）
                    ├▶ yudao-module-pay（PayTransferApi / PayWalletApi）
                    ├▶ yudao-module-trade-api（TradeOrderApi + 新增事件类）
                    └▶ yudao-module-system / yudao-module-infra（权限、字典、Job、Config）
trade ──依赖──▶ member、product、pay、promotion、trade-api     （不依赖 bonus）
member ──依赖──▶ system、infra                                   （不依赖 bonus、trade）
```

**trade 如何在支付 / 完成时通知 bonus？** 不引入 `trade → bonus` 依赖，采用**进程内领域事件**（沿用仓库既有范式）：

- 事件类定义在 `yudao-module-trade-api`（`TradeOrderPaidEvent`、`TradeOrderCompletedEvent`、`TradeOrderCanceledEvent`、`TradeOrderAfterSaleSuccessEvent`），只携带 ID 与关键时间（`orderId`、`payTime` / `receiveTime` 等）。
- trade 在业务事务内 `ApplicationEventPublisher.publishEvent(...)`。
- bonus 以 `@TransactionalEventListener(phase = AFTER_COMMIT)` 监听，**默认同步**（保证同一订单「支付 → 完成」事件顺序），再由对账 Job 兜底（§4.7）。
- 不沿用 `@EventListener + @Async`（现有 `CouponTakeByRegisterConsumer` 的写法）：它在事务提交前即可能执行，且打乱事件顺序。

> 备选「bonus 出 SPI 接口、trade 依赖 bonus-api」已否决：bonus 需要读订单与明细，会形成双向依赖。

### 1.3 模块内分层（沿用现有规范）

```
cn.sailstack.module.bonus
├── api/                         对外门面：BonusAccountApi（只读余额）、BonusIdentityApi（只读身份）
├── controller/admin/{域}/        管理端：config / snapshot / ledger / settlement / rotation / risk / identity
├── controller/app/{域}/          会员端：account（我的奖金）、team（我的团队）
├── service/{域}/                identity / productRule / snapshot / calculation / ledger / market / settlement / risk / config
├── manager/                     BonusOrderEventManager（快照 + 计算 + 冻结的编排）、BonusSettlementManager
├── convert/{域}/                MapStruct
├── dal/dataobject/              bonus_* DO（继承 TenantBaseDO）
├── dal/mysql/                   XxxMapper extends BaseMapperX
├── dal/redis/                   RedisKeyConstants（Job 锁、对账游标）
├── job/                         BonusReconcileJob / BusinessWeekJob / MarketRotationJob / SettlementJob / LedgerAuditJob
├── framework/                   模块配置、开关、业务时区
├── mq/consumer/                 订单事件、会员注册事件监听
└── enums/                       ErrorCodeConstants（1_020_xxx_xxx，全仓未占用）
```

Manager 层仅在「快照 + 计算 + 冻结」「周结编排」这类跨 Service 编排处引入，符合 `AGENTS.md` 的条件引入规则。

---

## 2. 旧分销的处置

| 方案 | 做法 | 评价 |
| --- | --- | --- |
| **A（采用）** | 保留 `trade_brokerage_*` 三表与全部代码；新增配置 `bonus.legacy-brokerage.enabled=false`，在 `TradeBrokerageOrderHandler.afterPayOrder / afterCancelOrder` 首行判断开关直接返回；新系统独立表、独立账本 | 风险最低：不动旧数据、可随时回退、影子期可对比 |
| B | 删除旧分销代码与表 | **否决**：违反「保留既有功能」；38 条提现单有财务含义 |
| C | 在旧表上扩展 PV / 身份 / 账本 | **否决**：字段语义冲突（分 vs PV、可覆盖余额 vs 追加流水），改造成本高于新建 |

**落地要求**：开关默认 `false`；旧分销在 dev 库当前为开启状态（审计 §2.5），切换前必须先关旧再开新，二者不得同时计奖；存量数据是否迁移为「期初余额」见 BQ-12。

---

## 3. 数据模型（分阶段建表，共 21 张 + 1 张可选）

> **通用约定**（以 `skills/design/db-designer.md` 为准，并在脚本头声明与既有表的差异）：
> - `id BIGINT AUTO_INCREMENT`；`tenant_id BIGINT NOT NULL DEFAULT 0`；`creator / create_time / updater / update_time / deleted BIT(1)`；无物理外键。
> - 金额 `DECIMAL(18,2)`、PV `DECIMAL(18,4)`、比例 `DECIMAL(6,4)`、汇率 `DECIMAL(18,6)`（BQ-06 已确认，舍入细则见 §4.11）；Java 侧全程 `BigDecimal`。
> - 唯一索引 `uk_`、普通索引 `idx_`，均以 `tenant_id` 为首列；唯一索引末列含 `deleted`。
> - DO 继承 `TenantBaseDO`；**只追加表**（账本流水、订单快照及明细快照、身份事件、三个配置版本表、操作日志）只插入不更新，Mapper 不提供 update / delete，并由 `BonusAppendOnlyInnerInterceptor` 在运行时兜底；计算记录只有金额字段不可变，状态类字段允许流转。
> - **租户作用域（BQ-11 已确认：默认单租户，保留多租户开关）**：所有奖金域表含 `tenant_id`，唯一索引以 `tenant_id` 为首列；「全平台唯一」在实现上即「租户内唯一」，单租户运营下二者等价；业务周、市场轮换、结算批次按租户生成（Job 沿用 `@TenantJob`）；代码不硬编码 `tenant_id`、不使用 `@TenantIgnore`，查询依赖框架租户拦截器；沿用 `yudao.tenant.enable`，不新增开关、不改其现值。

### 3.1 member 模块（阶段 1，推荐关系）

| 表 | 关键字段 | 约束 / 索引 |
| --- | --- | --- |
| `member_referral` | `member_id`、`referrer_id`、`bind_time`、`source`(REGISTER / ADMIN_FIX)、`is_valid`、`invalid_reason`、`invalid_time`、`fix_approval_id` | `uk_tenant_member_id(tenant_id, member_id, deleted)`；`idx_tenant_referrer_bind_time(tenant_id, referrer_id, bind_time)` |

- 推荐关系在**首次绑定时**写入，唯一索引保证一人只有一个推荐人；表里只保留当前关系。
- 有效性用 `is_valid` 标记（注销 / 失效 / 禁用 / 重复账号 / 异常欺诈由人工标记并留痕）；后台修正推荐关系必须走审批，前后值记入 `bonus_operation_log`，不改写任何历史订单快照。
- 「有效直推序号」不落冗余字段：按 `referrer_id` 分组、`is_valid = 1`、`bind_time` 升序实时计算，并在支付时**快照**到 `bonus_order_snapshot.buyer_direct_seq`（对应 BQ-02）。
- 闭包表 `member_referral_path`（祖先 / 后代 / 深度）推迟到阶段 4：它只用于市场子树业绩聚合，市场定义见 BQ-18。

### 3.2 bonus 模块

**阶段 1：身份、配置、快照、计算、账本、审计（11 张）**

| 表 | 用途 | 关键字段 | 约束 / 索引 |
| --- | --- | --- | --- |
| `bonus_member_identity` | 当前身份（便于查询） | `member_id`、`identity`(0 普通 / 10 分销员 / 20 老板)、`distributor_time`、`boss_time`（资格生效）、`rule_version_id` | `uk_member_id` |
| `bonus_identity_event` | 身份事件（事实来源，只追加） | `member_id`、`event_type`(DISTRIBUTOR_GRANTED / DISTRIBUTOR_REVOKED / BOSS_PROMOTED / BOSS_REVOKED)、`effective_time`、`source`(ADMIN / AUTO)、`trigger_referral_ids`(JSON)、`ref_order_id`、`evidence`(JSON：承诺书 / 培训 / 考试时间，本期可空)、`reason`、`rule_version_id`、`idempotent_key`、`operator` | `uk_idempotent_key`；`idx_member_type_time(tenant_id, member_id, event_type, effective_time)` |
| `bonus_product_rule_version` | 商品 PV 与参与开关（版本化，只追加） | `spu_id`、`sku_id`(可空：空 = SPU 级默认)、`is_gift_package`、`direct_enabled`、`incremental_enabled`、`market_pv_enabled`、`unit_pv DECIMAL(18,4)`、`version`、`effective_time`、`operator`、`reason` | `uk_sku_version(tenant_id, sku_id, version)`；`idx_spu(tenant_id, spu_id)` |
| `bonus_exchange_rate_version` | PV 兑人民币换算率版本 | `rate DECIMAL(18,6)`、`version`、`effective_time`、`operator`、`remark` | `uk_version(tenant_id, version)` |
| `bonus_rule_version` | 奖金规则版本 | `direct_first_rate`、`direct_boss_rate`、`incremental_rate`、`peer_rate`、`support_rate`（均 `DECIMAL(6,4)`）、`algorithm_version`、`version`、`effective_time`、`remark` | `uk_version(tenant_id, version)` |
| `bonus_order_snapshot` | 支付时快照头（不可变） | `order_id`、`buyer_id`、`referrer_id`、`buyer_direct_seq`、`referrer_identity`、`referrer_boss_effective_time`、`incremental_beneficiary_id`、`referral_path`(JSON)、`order_pv`、`direct_pv`、`incremental_pv`、`exchange_rate`、`rate_version_id`、`rule_version_id`、`business_week_id`、`pay_time`、`pay_price`(分，取自订单)、`snapshot_status`(COMPLETE / INCOMPLETE / SKIPPED)、`diagnostic`(JSON)、`is_shadow` | `uk_order_id(tenant_id, order_id)`；`idx_buyer_pay_time`；`idx_business_week` |
| `bonus_order_item_snapshot` | 明细 PV（不可变） | `snapshot_id`、`order_id`、`order_item_id`、`sku_id`、`count`、`unit_pv`、`item_pv`、`direct_enabled`、`incremental_enabled`、`rule_version_id` | `uk_order_item_id(tenant_id, order_item_id)` |
| `bonus_calculation_record` | 「为什么产生」 | `bonus_type`(10 直推 / 20 增量 / 30 平级 / 40 帮扶)、`beneficiary_id`、`source_member_id`、`source_order_id`(可空)、`incremental_order_key`(**可空生成列**：仅增量奖 = `source_order_id`，其余 NULL)、`base_pv`、`rate`、`exchange_rate`、`bonus_pv`、`amount DECIMAL(18,2)`、`status`(FROZEN / UNFROZEN / SETTLED / REVERSED / INVALID / SHADOW)、`idempotent_key`、`reason`(JSON)、`rule_version_id`、`calc_time` | `uk_idempotent_key`；`uk_order_type_beneficiary(tenant_id, source_order_id, bonus_type, beneficiary_id)`；**`uk_incremental_order(tenant_id, incremental_order_key)`** |
| `bonus_ledger_entry` | 「钱怎么变」（只追加） | `entry_no`、`member_id`、`entry_type`(FREEZE / UNFREEZE / SETTLE / REVERSE_* / ADJUST / DEDUCT)、`calculation_id`、`frozen_delta`、`settleable_delta`、`paid_delta`、`receivable_delta`（均带符号）、`*_after`（四桶余额快照）、`batch_id`、`source_order_id`、`related_entry_id`、`occurred_time`、`idempotent_key`、`operator`、`approver`、`remark` | `uk_entry_no`；`uk_idempotent_key`；`idx_member_time(tenant_id, member_id, occurred_time)` |
| `bonus_account` | 四桶余额（与流水对账） | `member_id`、`frozen_amount`、`settleable_amount`、`paid_amount`、`receivable_amount`、`version`(乐观锁) | `uk_member_id` |
| `bonus_operation_log` | 后台操作审计（只追加） | `operator_id`、`action`、`biz_type`、`biz_id`、`before_value`(JSON)、`after_value`(JSON)、`result`、`ip`、`remark` | `idx_biz(tenant_id, biz_type, biz_id)` |

**阶段 4：业务周与市场轮换（4 张）**

| 表 | 关键字段 | 约束 / 索引 |
| --- | --- | --- |
| `bonus_business_week` | `week_no`(如 2026W49)、`start_time`、`end_time`(开区间)、`timezone`、`status`(OPEN / CLOSED / SETTLED) | `uk_week_no(tenant_id, week_no)`；`uk_start_time(tenant_id, start_time)` |
| `bonus_market_performance` | `week_id`、`owner_id`(老板)、`market_id`(直推下级)、`pv_total`、`order_count`、`rank`、`tie_flag` | `uk_week_owner_market(tenant_id, week_id, owner_id, market_id)` |
| `bonus_market_rotation` | `week_id`、`owner_id`、`batch_no`、`random_seed`、`algorithm_version`、`executed_time`、`status` | **`uk_week_owner(tenant_id, week_id, owner_id)`**（每位老板每周一份） |
| `bonus_market_rotation_item` | `rotation_id`、`market_id`、`label`(1 / 2 / 3 / 0 无)、`in_candidate`、`tie_flag`、`draw_order` | `uk_rotation_market(tenant_id, rotation_id, market_id)` |

**阶段 6：风控与审批（2 张）**

| 表 | 关键字段 | 约束 / 索引 |
| --- | --- | --- |
| `bonus_risk_case` | `case_no`、`order_id`、`member_id`、`risk_type`(REFUND / CHARGEBACK / FRAUD / ORDER_ERROR / PARTIAL_AFTER_SALE / MANUAL)、`status`(OPEN / REVIEWING / RESOLVED_RELEASE / RESOLVED_REVERSE)、`source`、`freeze_scope`、`resolution`、`approval_id`、`operator`、`remark` | `uk_case_no`；`idx_order_status(tenant_id, order_id, status)` |
| `bonus_approval` | `biz_type`(REVERSE / RISK_RELEASE / RELATION_FIX / PV_CHANGE / IDENTITY_GRANT / IDENTITY_REVOKE)、`biz_id`、`applicant_id`、`approver_id`、`status`(PENDING / APPROVED / REJECTED / EXECUTED)、`reason`、`before_value`(JSON)、`after_value`(JSON)、`approved_time` | `idx_biz(tenant_id, biz_type, biz_id)`；Service 强制 `applicant ≠ approver` |

**阶段 7：结算与提现（2 张 + 1 张可选）**

| 表 | 关键字段 | 约束 / 索引 |
| --- | --- | --- |
| `bonus_settlement_batch` | `batch_no`、`week_id`、`cutoff_time`、`status`(DRAFT / REVIEWED / LOCKED / PAID / CLOSED)、`total_amount`、`member_count`、`reviewer_id`、`review_time`、`lock_time` | `uk_batch_no`；`uk_week(tenant_id, week_id)` |
| `bonus_settlement_detail` | `batch_id`、`member_id`、`bonus_type`、`amount`、`calculation_ids`(JSON)、`status`、`pay_transfer_id` | `uk_batch_member_type(tenant_id, batch_id, member_id, bonus_type)` |
| `bonus_withdraw`（可选，视 BQ-13） | 提现申请单：`no`、`member_id`、`amount`、`fee_amount`、`type`、`status`、`audit_*`、`pay_transfer_id` | `uk_no` |

### 3.3 trade 模块（本期无 DDL 改动）

| 改动 | 内容 |
| --- | --- |
| `trade-api` 新增事件类 | `TradeOrderPaidEvent(orderId, payOrderId, payTime)`、`TradeOrderCompletedEvent(orderId, receiveTime)`、`TradeOrderCanceledEvent(orderId, cancelType, paid)`、`TradeOrderAfterSaleSuccessEvent(orderId, orderItemId, refundPrice, allRefunded)` |
| `trade-api` 扩展 `TradeOrderApi` | 新增 `getOrderItemList(orderId)` 与对账用只读分页查询（按 `pay_time` / `receive_time` 游标）；既有方法不动 |
| `trade` 发布事件 | `updateOrderPaid:288`（支付）、`receiveOrder0:528`（完成）、`cancelOrder0:642`（取消）、`updateOrderItemWhenAfterSaleSuccess:872`（售后）事务内 publish |
| 旧分销开关 | `TradeBrokerageOrderHandler` 首行判断 `bonus.legacy-brokerage.enabled`，默认 false |

> 过渡口径（BQ-10）：本期以 `trade_order.status=30 且 receive_time 非空` 作为「全部明细完成」；`trade_order_item` 不加履约列，虚拟权益开通延后到交付模型落地。

### 3.4 ER 关系（文字）

```
member_user 1─1 member_referral 1─n member_referral_path
member_user 1─1 bonus_member_identity 1─n bonus_identity_event
product_sku 1─n bonus_product_rule_version
trade_order 1─1 bonus_order_snapshot 1─n bonus_order_item_snapshot
bonus_order_snapshot 1─n bonus_calculation_record 1─n bonus_ledger_entry
member_user 1─1 bonus_account
bonus_business_week 1─n bonus_market_performance ；1─n bonus_market_rotation 1─n bonus_market_rotation_item
bonus_business_week 1─1 bonus_settlement_batch 1─n bonus_settlement_detail
trade_order 1─n bonus_risk_case 1─n bonus_approval
```

### 3.5 DDL 落地方式

- **目录**：`script/sql/bonus/`，文件名遵循 `db-designer.md`：`{YYYY_MM_DD}-{表名}-create_table.sql`；结构变更一律新增 `{日期}-{表名}-add_xxx_column.sql`，不改历史文件。
- **入库**：`.gitignore:86` 的 `script/sql/**` 会使这些脚本无法提交，需增加例外（先 `!script/sql/bonus/` 再 `!script/sql/bonus/**`，并修正 `:83-84` 的注释）。
- **与生成器的关系**：`tools/sql-generator` 以 DO 为输入生成脚本；本期奖金域脚本先手写并与生成物格式保持一致（列注释、索引行尾证据注释），是否接入生成器在阶段 1 评估。
- **升级 / 回滚**：每张表配 `DROP TABLE` 回滚语句（仅在独立测试库演练，执行须授权）；菜单 / 字典 / 权限用 `INSERT ... SELECT ... WHERE NOT EXISTS` 幂等写入。
- **执行纪律**：只提供脚本，不在 `qdp-pro` 执行；验证在独立测试库 + H2 单测 DDL。

---

## 4. 关键设计

### 4.1 支付成功：快照 + 冻结（幂等）

```
pay 回调 → trade.updateOrderPaid（既有事务）
   ├─ 既有校验与 CAS 更新
   ├─ publishEvent(TradeOrderPaidEvent)        ← 新增，事务内
   └─ 提交
        ↓ AFTER_COMMIT（同步）
bonus.onOrderPaid(orderId)
   ├─ 幂等：insert bonus_order_snapshot，uk_order_id 冲突 → 已处理，直接返回
   ├─ 读取：订单 + 明细（TradeOrderApi）、推荐关系与序号（MemberReferralApi）、
   │        推荐人身份（bonus_member_identity）、SKU PV 版本、汇率版本、规则版本、业务周
   ├─ 写快照与明细快照；快照不全 → snapshot_status=INCOMPLETE + diagnostic，不猜
   └─ 计算（同一事务）：
        ├─ 直推奖：seq ∈ {1,2} → 30%；seq ≥ 3 且支付时推荐人已是老板 → 55%；否则 0
        ├─ 增量奖：见 §4.2
        └─ 每笔 insert bonus_calculation_record + bonus_ledger_entry(FREEZE) + 更新 bonus_account
```

- **幂等键**：`bonus:{type}:{orderId}:{beneficiaryId}`，同时落唯一索引。
- **影子模式**：`bonus.shadow-mode=true` 时只写 `is_shadow=1 / status=SHADOW` 的记录，不写账本、不动余额。
- **不阻塞支付**：奖金处理在订单事务提交之后，失败不影响订单已支付状态；失败由对账 Job 补单（§4.7）。

### 4.2 增量奖：直属市场边界 + 唯一归属（V1.7 已关闭规则）

```
受益人 A = referrer(referrer(buyer))            // 买家的上上级
当且仅当：
  ① buyer ∈ firstTwo(referrer(buyer))           // 买家是其直接推荐人的前两名有效直推（支付时快照）
  ② A 在 payTime 时已是老板且 boss_time ≤ payTime
  ③ 订单中存在 incremental_enabled 的明细
→ amount = Σ(明细数量 × 单品PV，仅启用明细) × 25% × 锁定汇率

唯一归属：
  唯一推荐树下，一笔订单的上上级至多一人 → 受益人天然唯一
  DB 兜底：uk_incremental_order(tenant_id, incremental_order_key)
          incremental_order_key 为生成列 = (bonus_type = 增量 ? source_order_id : NULL)
          （MySQL 唯一索引允许多个 NULL，故只约束增量奖）
  不可唯一判定（快照不全 / 人工改绑歧义）→ 不发放，落 diagnostic 待人工
```

- **禁止**任何「沿祖先链遍历给所有老板发奖」的实现。
- 上级 U（A 的推荐人）只能对「A 直接推荐的会员」的订单计奖（它们是 U 的下级的下级），拿不到 B1 / B2 / C1 / C2 → 满足 AT-26。
- 增量奖去重**不影响**同一订单的独立直推奖（两者 `bonus_type` 不同）。

### 4.3 解冻

```
on TradeOrderCompletedEvent
  can_unfreeze =
      order.pay_status = true
      and order.status = COMPLETED(30) and order.receive_time is not null     // 过渡口径，BQ-10
      and 不存在 status ∈ {OPEN, REVIEWING} 的 bonus_risk_case(order_id)
  → 逐笔 calculation: FROZEN → UNFROZEN；追加 ledger(UNFREEZE)：frozen −x，settleable +x
  → 幂等键 bonus:unfreeze:{calculationId}
```

- 本版不做部分明细解冻；风险冻结的订单在案件解除后由 `BonusReconcileJob` 补解冻。
- 订单完成后发生售后全退（`cancelOrderByAfterSale` 把 `COMPLETED` 回退为 `CANCELED`）→ 创建风险案件，不自动扣减（§4.6）。

### 4.4 业务周与市场轮换（门禁 BQ-18）

- 业务周：`[周一 00:10:00, 下周一 00:10:00)`，半开区间；时区配置项 `bonus.business-timezone`（默认 `Asia/Shanghai`，不硬编码）；边界测试覆盖 `00:09:59` 与 `00:10:00`（AT-20）。
- **市场 / 团队分支**（待 BQ-18 确认）：对每位老板 A，A 的每个直推下级 m 及其子树为一个市场（`market_id = m`）；业绩 = 上一完整业务周内该子树已完成有效礼包订单的 PV（取自 `bonus_order_snapshot`，按支付时路径归属）。
- 轮换：每位老板每周一份 `bonus_market_rotation`（`uk_week_owner` 幂等）；按业绩取前 3 候选，第 3 名并列时随机补足；候选池中等概率、不放回抽 2 个标记市场 1 / 2，其余市场 3+；0 / 1 / 2 个市场按需求 §5.3 处理。
- 随机：`SecureRandom`，保存 `random_seed`、`batch_no`、`algorithm_version`，可复现；Job 每周一 00:15 执行，Lock4j 锁 `bonus:rotation:{weekNo}`。
- 市场 1 / 2 / 3+ 标签**不进入任何奖金公式**（BQ-03 未关闭前仅统计与快照）。

### 4.5 账本模型（账务安全核心）

| 桶 | 含义 | 增加 | 减少 |
| --- | --- | --- | --- |
| `frozen` | 冻结 | FREEZE（支付计提） | UNFREEZE；REVERSE_FREEZE（冻结中冲正） |
| `settleable` | 已解冻、可结算 | UNFREEZE；派生奖直接入账（平级 / 帮扶） | SETTLE；REVERSE_SETTLEABLE |
| `paid` | 已发放 | SETTLE | REVERSE_PAID（同时 `receivable` +x） |
| `receivable` | 待追回 | REVERSE_PAID | DEDUCT（从未来可结算奖金抵扣） |

- 流水只追加，`bonus_account` 与流水在同一事务内更新（乐观锁 `version`），`LedgerAuditJob` 每日校验 `SUM(流水) = 账户余额 = 结算明细`。
- 冲正 = 新增负数流水并 `related_entry_id` 指向原流水；原流水永不修改。
- Mapper 层对只追加表只暴露查询方法；`BonusAppendOnlyInnerInterceptor` 在 MyBatis-Plus 更新钩子上兜底，任何对这 8 张表的 UPDATE / DELETE 都会被拒绝。计算记录只允许带原状态条件的状态流转，金额字段不可变。
- 金额全程 `BigDecimal`；对接 pay（分为单位）时 `amount.multiply(100)` 精确转换。

### 4.6 风控、审批与冲正

- 触发：售后成功（部分或全部）、已支付订单取消、支付渠道退款 / 拒付同步、后台手工 → 创建 `bonus_risk_case`，关联奖金保持冻结 / 已解冻的标记「风险冻结」，**不自动扣减**。
- 审批：`bonus_approval`（申请 ≠ 审批，权限 `bonus:approval:create` / `audit`）；通过后执行：
  - 冻结中 → `REVERSE_FREEZE`；已解冻未结算 → `REVERSE_SETTLEABLE`；已发放 → `REVERSE_PAID` + `receivable`（后续 `DEDUCT` 抵扣，不调用银行卡扣款）。
  - 派生奖（平级 / 帮扶）以原奖金为基数的部分，按审批结果同步追加冲减流水。
- 无审批或权限不足 → 拒绝并记录权限校验结果（AT-22）。

### 4.7 事件可靠性与对账

- 进程内事件无持久化：进程在「订单事务提交后、监听器执行前」崩溃会丢事件。
- 兜底 `BonusReconcileJob`（每 5 分钟）：经 `TradeOrderApi` 游标扫描
  ① `pay_status=true 且 pay_time ≥ 游标` 且无快照的订单 → 补跑 `onOrderPaid`；
  ② `status=30 且 receive_time ≥ 游标` 且仍有 FROZEN 计算记录的订单 → 补跑解冻；
  ③ 风险案件解除后未解冻的订单。
- 两条路径都靠唯一键幂等，重复执行不产生第二份快照或流水。
- 关键日志带 `order_id / member_id / calculation_id / batch_id / idempotent_key`。

### 4.8 身份与晋升

- 分销员：本期由后台人工登记 `DISTRIBUTOR_GRANTED`（上传凭证可选；承诺书 / 培训 / 考试流程后续接入，字段预留 `evidence`）。
- 老板：正式分销员且**有效直推 ≥ 2** 时自动写 `BOSS_PROMOTED`，`boss_time` 即增量奖资格生效时点。触发点：会员注册事件（`MemberUserCreateMessage`，AFTER_COMMIT）、资格登记、推荐关系有效性变更。
- 假设（待 BQ-20 确认）：取得分销员身份时已有 ≥ 2 名有效直推的，在登记时立即晋升。
- 第三市场拓展状态只是 `identity=20` 的展示标签，不限制任何账号功能。
- 身份只追加事件；撤销仅影响撤销时点之后的新订单（BQ-08）。

### 4.9 开关与灰度

| 开关 | 默认 | 作用 |
| --- | --- | --- |
| `bonus.enabled` | false | 总开关 |
| `bonus.shadow-mode` | true | 影子计算：只算不入账 |
| `bonus.direct-bonus.enabled` | false | 直推奖 |
| `bonus.incremental-bonus.enabled` | false | 增量奖 |
| `bonus.unfreeze.enabled` | false | 解冻 |
| `bonus.settlement.enabled` | false | 周结 |
| `bonus.rotation.enabled` | false | 市场轮换 |
| `bonus.legacy-brokerage.enabled` | **false** | 关闭旧分销 |

### 4.10 前端落点

- **管理后台**（`yudao-ui/yudao-ui-admin-vue3`）：新增 `src/api/bonus/*` 与 `src/views/bonus/{config,snapshot,ledger,settlement,rotation,risk,identity}`；菜单与权限点由 `system_menu` 初始化脚本提供。
- **用户端**（`yudao-ui/yudao-mall-uniapp`）：`pages/commission/*` 改接新接口（我的奖金、我的团队）；`sheep/platform/share.js` 的绑定调用改为新接口 `PUT /app-api/member/referral/bind`。资格流程、承诺书、培训、考试页面本期不做。

### 4.11 精度与舍入规范（BQ-06 已确认）

| 项 | 规则 |
| --- | --- |
| 存储类型 | PV `DECIMAL(18,4)`；人民币 `DECIMAL(18,2)`；汇率 `DECIMAL(18,6)`；比例 `DECIMAL(6,4)`；Java 侧全程 `BigDecimal`，禁止 `double / float` 参与记账计算 |
| 明细 PV | `count × unit_pv`（scale 4，精确） |
| 订单 PV / 计奖基数 PV | Σ 明细 PV（scale 4，精确） |
| 单笔奖金 PV（记录用） | `HALF_UP(基数PV × 比例, 4)` |
| 单笔奖金人民币 | `HALF_UP(基数PV × 比例 × 锁定汇率, 2)`：最后一步一次性舍入，不逐步舍入 |
| 平级奖励 | 基数 = B 当周可结算「推广 + 增量」− 已批准冲正；`HALF_UP(基数 × 40%, 2)` |
| 帮扶奖金池 | 基数 = A 当周其他可结算净额（不含帮扶本身）− 已批准冲正；`HALF_UP(基数 × 20%, 2)` |
| 帮扶单人金额 | `DOWN(奖金池 ÷ N, 2)`；差额 `奖金池 − N × 单人 ≥ 0` 不发放、不结转（由「余数不分配」推导） |
| 冲正金额 | 取原流水金额的相反数，不重新计算 |
| 对接 pay | `amount × 100` 精确转为分（`long`），转换前断言 scale ≤ 2 |
| 舍入粒度 | 每笔奖金记录独立舍入，不做汇总后舍入 |

示例：单品 PV 120 × 2 = 240 PV；30% → 72 PV；汇率 1 → ¥72.00（AT-21）。8,000 PV × 25% = 2,000 PV → ¥2,000.00（AT-06）。帮扶池 ¥2,000 ÷ 3 → 每人 ¥666.66，差额 ¥0.02 不发放。

---

## 5. 技术风险与应对

| 风险 | 应对 |
| --- | --- |
| 事务边界：快照 + 计算 + 冻结必须原子 | 三者同一事务；失败整体回滚，由对账 Job 重试 |
| 支付回调与奖金解耦后的「支付成功但奖金延迟」 | 同步 AFTER_COMMIT 使延迟通常为毫秒级；对账 Job 兜底；接受该语义（已在计划 §9 认可可靠消息 + 补偿） |
| 同一订单并发回调 | `uk_order_id` 唯一索引 + `updateOrderPaid` 既有幂等 |
| 同一会员并发记账 | `bonus_account.version` 乐观锁 + 幂等键 |
| 结算 / 轮换 Job 重入 | Lock4j + `uk_week` / `uk_week_owner` |
| MySQL 无部分唯一索引 | 可空生成列 `incremental_order_key` + 唯一索引 |
| 金额精度 | `BigDecimal` 全程；舍入规则已确认（§4.11） |
| 子树业绩聚合性能 | 闭包表 `(tenant_id, ancestor_id, depth)` 索引；中短期无分库分表需求 |
| 事件顺序 | 默认同步 AFTER_COMMIT；若改异步需状态机幂等 |
| 旧分销双发 | 旧 handler 开关默认关；上线顺序「先关旧、影子比对、再开新」 |

---

## 6. 实施顺序（阶段 1–9 映射）

| 阶段 | 交付 | 建表 | 前置门禁 |
| --- | --- | --- | --- |
| 1 基础（已实现） | 模块骨架；身份 / 配置 / 快照 / 计算 / 账本 / 账户 / 审计 11 张 + `member_referral`；DDL 规范与入库；开关；配置 API；权限点；计算器与约束测试 | 11 + 1 | **已满足**（BQ-06、BQ-11 于 2026-12-01 关闭） |
| 2 推荐与身份 | 绑定（唯一 + 防环 + 有效标记）；分销员登记；满 2 名有效直推自动晋升；uniapp「我的团队」 | — | 阶段 1；BQ-02、BQ-17、BQ-20 |
| 3 快照 + 直推佣金 | trade 事件与 `TradeOrderApi` 扩展；快照；30% / 55%；冻结；对账 Job；旧分销开关；订单奖金查询；后台快照页 | — | 阶段 2；BQ-10、BQ-12、BQ-14、BQ-16 |
| 4 业务周 + 市场轮换 | 周计算器；市场业绩；候选池 / 并列 / 随机留痕；周快照；闭包表 `member_referral_path`（若 BQ-18 确认按子树聚合） | 4（+1） | 阶段 3；BQ-03、BQ-09、BQ-18 |
| 5 增量佣金 | 边界查询；唯一归属；25% | — | 阶段 3；BQ-02 |
| 6 解冻 + 风控 + 冲正 | 完成事件解冻；风险案件；审批；负数流水；待追回 | 2 | 阶段 3；BQ-10、BQ-14 |
| 7 平级 + 帮扶 + 周结 | 批次、复核、锁定、发放；提现（视 BQ-13） | 2（+1） | 阶段 6；BQ-04、BQ-05、BQ-07、BQ-13、BQ-19 |
| 8 后台与运维 | 账本 / 结算 / 风控 / 配置页；监控；导出；操作手册 | — | 阶段 7 |
| 9 联调与灰度 | AT-01～AT-26；并发 / 幂等 / 重试；回放；影子对账 | — | 全部 |

---

## 7. 与现有工程的对接清单（文件级预判，阶段 1 才动）

| 文件 | 改动 |
| --- | --- |
| `pom.xml`（根） | 增加 `<module>yudao-module-bonus</module>` |
| `yudao-server/pom.xml` | 增加 `yudao-module-bonus` 依赖 |
| `yudao-module-bonus/pom.xml` | 新建；依赖 member、product、pay、trade-api、system、infra、protection、job |
| `AGENTS.md`、`CLAUDE.md`、`docs/README.md` | 模块表与索引登记 bonus |
| `yudao-module-member/.../api/referral/MemberReferralApi.java` | 新增只读门面 |
| `yudao-module-member/.../controller/app/referral/AppMemberReferralController.java` | 新增绑定接口 |
| `yudao-module-mall/yudao-module-trade-api/.../api/order/event/*.java` | 新增 4 个事件类 |
| `yudao-module-mall/yudao-module-trade-api/.../api/order/TradeOrderApi.java` | 增加 `getOrderItemList` 与对账查询 |
| `yudao-module-mall/yudao-module-trade/.../TradeOrderUpdateServiceImpl.java` | 4 处 `publishEvent` |
| `yudao-module-mall/yudao-module-trade/.../TradeBrokerageOrderHandler.java` | 首行加旧分销开关 |
| `yudao-server/src/main/resources/application.yaml` | `bonus.*` 配置段 |
| `.gitignore` | `script/sql/bonus/` 例外 |
| `script/sql/bonus/*.sql` | 建表 / 回滚 / 菜单 / 字典 |
| `UI/yudao-ui-admin-vue3/src/{api,views}/bonus/*` | 新增 |
| `UI/yudao-mall-uniapp/pages/commission/*`、`sheep/platform/share.js`、`sheep/api/trade/brokerage.js` | 改接新接口 |

---

## 8. 待决策项

见 `docs/business-open-questions.md`。BQ-06、BQ-11 已关闭（2026-12-01），**阶段 1 门禁已满足**；阶段 2 门禁为 BQ-02、BQ-17、BQ-20。其余 P0 项按 §6 的门禁分批关闭；任一阶段若其门禁未关闭，只做该阶段中不依赖该口径的部分，不得用默认值代替业务决策。
