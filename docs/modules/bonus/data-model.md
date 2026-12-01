# bonus 模块 - 数据模型

> 建表脚本：`script/sql/bonus/2026_12_01-*-create_table.sql`（MySQL）；回滚：`script/sql/bonus/rollback/`。
> 阶段 1 共 12 张表：bonus 模块 11 张，另有一张 `member_referral` 归属 member 模块（推荐关系）。

## 1. 通用约定

| 项 | 约定 |
| --- | --- |
| 主键 / 租户 | `id BIGINT AUTO_INCREMENT`、`tenant_id BIGINT NOT NULL DEFAULT 0`（所有表；BQ-11：默认单租户运营，代码不硬编码租户编号） |
| 审计字段 | `creator / create_time / updater / update_time / deleted BIT(1)` |
| 精度（BQ-06） | 金额 `DECIMAL(18,2)`、PV `DECIMAL(18,4)`、比例 `DECIMAL(6,4)`、汇率 `DECIMAL(18,6)`；Java 侧 `BigDecimal` |
| 布尔 | `TINYINT` + `is_` 前缀（如 `is_gift_package`） |
| 索引 | `idx_tenant_{列}` / `uk_tenant_{列}`，`tenant_id` 为首列 |
| 唯一索引与 `deleted` | 可变状态表含 `deleted`；**只追加表不含 `deleted`**（逻辑删除不得释放幂等键与账务键） |
| 外键 | 无物理外键，关联关系由应用层维护 |

## 2. 表清单

### 2.1 `member_referral`（member 模块）会员推荐关系

| 列 | 类型 | 说明 |
| --- | --- | --- |
| member_id | BIGINT | 被推荐会员；一名会员只有一个推荐人 |
| referrer_id | BIGINT | 推荐人 |
| bind_time | DATETIME | 绑定时间；有效直推序号按 referrer_id 分组、`is_valid = 1`、bind_time 升序计算 |
| source | TINYINT | 0 注册绑定 / 10 后台修正 |
| is_valid | TINYINT | 是否有效直推；注销 / 失效 / 禁用 / 重复账号 / 异常欺诈由人工标记 |
| invalid_reason / invalid_time | VARCHAR(255) / DATETIME | 无效原因与时间 |
| fix_approval_id | BIGINT | 最近一次后台修正关联的审批编号 |

唯一键：`uk_tenant_member_id (tenant_id, member_id, deleted)`；索引：`idx_tenant_referrer_bind_time (tenant_id, referrer_id, bind_time)`。

### 2.2 `bonus_member_identity` 会员奖金身份（当前态）

| 列 | 说明 |
| --- | --- |
| member_id | 会员 |
| identity | 0 普通 / 10 分销员 / 20 老板 |
| distributor_time | 取得分销员身份时间 |
| boss_time | 晋升老板时间，即增量奖资格生效时间 |
| rule_version_id / version | 晋升时适用的规则版本 / 乐观锁 |

唯一键：`uk_tenant_member_id (tenant_id, member_id, deleted)`。事实来源是 `bonus_identity_event`。

### 2.3 `bonus_identity_event` 身份事件（只追加）

| 列 | 说明 |
| --- | --- |
| member_id / event_type | 10 分销员授予 / 11 撤销 / 20 老板晋升 / 21 撤销 |
| effective_time | 生效时间 |
| source | 0 后台操作 / 10 系统自动 |
| trigger_referral_ids | JSON，触发事件的有效直推会员数组 |
| ref_order_id | 依据的礼包订单 |
| evidence | JSON，承诺书 / 培训 / 考试时间等（本期流程未建设，可空） |
| rule_version_id / idempotent_key / reason / operator_id | — |

唯一键：`uk_tenant_idempotent_key (tenant_id, idempotent_key)`；索引：`idx_tenant_member_type_time (tenant_id, member_id, event_type, effective_time)`。

### 2.4 `bonus_product_rule_version` 商品奖金规则版本（只追加）

| 列 | 说明 |
| --- | --- |
| spu_id / sku_id | SKU 为 0 表示该 SPU 的默认规则 |
| version | 同一 SKU 内从 1 递增 |
| is_gift_package / direct_enabled / incremental_enabled / market_enabled | 是否尊享礼包 / 参与直推 / 参与增量 / 计入市场业绩 |
| unit_pv | DECIMAL(18,4) 单品 PV |
| effective_time / reason / remark | — |

唯一键：`uk_tenant_sku_version (tenant_id, sku_id, version)`；索引：`idx_tenant_spu (tenant_id, spu_id)`。

### 2.5 `bonus_exchange_rate_version` PV 换算率版本（只追加）

`version`、`rate DECIMAL(18,6)`、`effective_time`、`reason`、`remark`。唯一键：`uk_tenant_version (tenant_id, version)`。

### 2.6 `bonus_rule_version` 奖金规则版本（只追加）

`version`、`direct_first_rate`、`direct_boss_rate`、`incremental_rate`、`peer_rate`、`support_rate`（均 DECIMAL(6,4)）、`algorithm_version`、`effective_time`、`reason`、`remark`。唯一键：`uk_tenant_version (tenant_id, version)`。

### 2.7 `bonus_order_snapshot` 订单支付快照（只追加、不可变）

| 列 | 说明 |
| --- | --- |
| order_id / buyer_id | 来源订单 / 购买会员 |
| referrer_id / buyer_direct_seq | 购买会员的直接推荐人 / 其在推荐人有效直推中的序号（支付时锁定） |
| referrer_identity / referrer_boss_time | 推荐人身份 / 晋升老板时间 |
| incremental_beneficiary_id | 增量佣金唯一受益老板 |
| referral_path | JSON，支付时锁定的推荐关系路径 |
| order_pv / direct_pv / incremental_pv | DECIMAL(18,4) 订单 PV / 参与直推的 PV / 参与增量的 PV |
| exchange_rate / rate_version_id / rule_version_id | 锁定的换算率与版本 |
| business_week_id | 支付时所属业务周（阶段 4 起写入） |
| pay_time / pay_price | 支付时间 / 实付金额（分） |
| snapshot_status | 10 完整 / 20 不完整 / 30 跳过 |
| diagnostic / is_shadow | 诊断信息 / 是否影子模式 |

唯一键：`uk_tenant_order_id (tenant_id, order_id)`；索引：`idx_tenant_buyer_pay_time`、`idx_tenant_business_week`。

### 2.8 `bonus_order_item_snapshot` 订单明细快照（只追加、不可变）

`snapshot_id`、`order_id`、`order_item_id`、`spu_id`、`sku_id`、`count`、`unit_pv`、`item_pv`、`direct_enabled`、`incremental_enabled`、`product_rule_version_id`。唯一键：`uk_tenant_order_item_id (tenant_id, order_item_id)`。

### 2.9 `bonus_calculation_record` 奖金计算记录（金额不可变，仅状态流转）

| 列 | 说明 |
| --- | --- |
| bonus_type | 10 直推 / 20 增量 / 30 平级 / 40 帮扶 |
| beneficiary_id / source_member_id / source_order_id | 受益人 / 来源会员 / 来源订单（派生奖金为空） |
| incremental_order_key | **生成列**：`CASE WHEN bonus_type = 20 THEN source_order_id ELSE NULL END` |
| base_pv / rate / exchange_rate / bonus_pv / amount | 基数 PV / 比例 / 汇率 / 奖金 PV / 人民币金额 |
| status | 10 冻结 / 20 已解冻 / 30 已结算 / 40 已冲正 / 50 已作废 / 90 影子 |
| business_week_id / settle_week_id / settle_batch_id | 支付时业务周 / 实际结算周 / 结算批次 |
| snapshot_id / rule_version_id / idempotent_key / reason | 依据快照 / 规则版本 / 幂等键 / 计算过程（JSON） |
| unfreeze_time / settled_time / calc_time / is_shadow / version | — |

唯一键（均不含 deleted）：

- `uk_tenant_idempotent_key (tenant_id, idempotent_key)`
- `uk_tenant_order_type_beneficiary (tenant_id, source_order_id, bonus_type, beneficiary_id)`：同一订单 + 同一奖金类型 + 同一受益人只有一条
- `uk_tenant_incremental_order_key (tenant_id, incremental_order_key)`：增量佣金一单一条；其它类型该列为 NULL，不参与唯一性

索引：`idx_tenant_beneficiary_status`、`idx_tenant_source_member`。

### 2.10 `bonus_ledger_entry` 账本流水（只追加）

| 列 | 说明 |
| --- | --- |
| entry_no / member_id / entry_type | 流水号 / 会员 / 10 冻结 20 解冻 30 结算发放 40 冲正-冻结 41 冲正-可结算 42 冲正-已发放 50 人工调整 60 追回抵扣 |
| bonus_type / calculation_id | 奖金类型 / 关联计算记录 |
| frozen_delta / settleable_delta / paid_delta / receivable_delta | 四桶带符号增减 |
| frozen_after / settleable_after / paid_after / receivable_after | 变更后四桶余额 |
| batch_id / source_order_id / related_entry_id | 结算批次 / 来源订单 / 被冲正的原流水 |
| occurred_time / idempotent_key / operator_id / approver_id / remark | — |

唯一键：`uk_tenant_entry_no (tenant_id, entry_no)`、`uk_tenant_idempotent_key (tenant_id, idempotent_key)`；索引：`idx_tenant_member_time (tenant_id, member_id, occurred_time)`。

### 2.11 `bonus_account` 会员奖金账户

`member_id`、`frozen_amount`、`settleable_amount`、`paid_amount`、`receivable_amount`（DECIMAL(18,2)）、`version`。唯一键：`uk_tenant_member_id (tenant_id, member_id, deleted)`。余额由流水汇总而来，本表只做同事务维护的快照。

### 2.12 `bonus_operation_log` 后台操作审计日志（只追加）

`operator_id`、`operator_type`（0 后台用户 / 10 系统）、`action`、`biz_type`、`biz_id`、`before_value` / `after_value`（JSON）、`reason`、`result`、`ip`、`remark`。索引：`idx_tenant_biz (tenant_id, biz_type, biz_id)`、`idx_tenant_operator_time`。

## 3. 关系

```
member_user 1─1 member_referral
member_user 1─1 bonus_member_identity 1─n bonus_identity_event
product_sku 1─n bonus_product_rule_version
trade_order 1─1 bonus_order_snapshot 1─n bonus_order_item_snapshot
bonus_order_snapshot 1─n bonus_calculation_record 1─n bonus_ledger_entry
member_user 1─1 bonus_account
```

## 4. 后续阶段的表

阶段 4（业务周与市场轮换）：`bonus_business_week`、`bonus_market_performance`、`bonus_market_rotation`、`bonus_market_rotation_item`；阶段 6（风控审批）：`bonus_risk_case`、`bonus_approval`；阶段 7（结算）：`bonus_settlement_batch`、`bonus_settlement_detail`、`bonus_withdraw`（视 BQ-13）。会员推荐关系闭包表 `member_referral_path` 推迟到阶段 4（依赖 BQ-18 市场定义）。表设计见 `docs/architecture-proposal.md` §3。
