# C04 ID 映射方案（A 商城 → B 商城）

> 生成时间：2026-12-01 00:41（+0800；首稿之后有修订，此为最后修订时间，首稿时间见 `执行总进度.md` 变更日志）。任务：T3-03、T3-07。执行工具：ZCode。
> **依据**：`A02` / `B02`（主键与索引）、`A04` / `B04`（关联）、`B05` §3（主键保留的框架源码核对）、`B09` §8，以及 2026-11-30 23:58 对两边各做的一次只读查询（来源库 30 张表的主键范围与 2 张无主键表的逻辑键范围、目标库 20 张表的主键范围与 30 张表的自增游标）。本文件不含任何个人信息或凭据。
> **性质**：执行工具的建议方案。用户 id 是否保持不变（Q-013）、迁入哪个租户（Q-016）需要用户确认；本文只给出方案与依据。

## 1. 结论摘要

1. **建议保留来源主键**（方案甲）：用户、地址、商品、SKU、类目、品牌、订单、订单明细、售后单、支付单、退款单等主实体直接沿用 A 的 id。依据：两边现有数据的 id 区间完全不重叠（§2）；A 库有 59 张表带 `uid` 列，用户 id 还以文本形式内嵌在推荐树的路径串和 IM 账号中，保持不变可以省去大量改写与出错面。
2. **保留主键只能通过单条插入或受控 SQL 实现**：B 的批量插入方法在自增主键模式下不带主键列（`B05` §3）。数据量很小（必要范围内约 1 万行），逐条插入的性能可以接受。
3. **目标库里与迁移相关的空表有 9 张，其中 7 张在按 A 的 id 写入后必须抬高自增游标**（售后单、分销三表、营销三表），否则 B 之后新增的第一条记录会因主键冲突而写入失败。
4. **三类数据不保留来源 id**：由 B 分配新 id 的记录（订单日志、售后日志、钱包、钱包流水、收藏）、合并进其它表的数据（商品描述、类目绑定、发货单）、以及需要新生成的记录（占位支付渠道、期初流水）。它们用「业务唯一键 + 映射表」保证重跑不重复。
5. **所有 id 关系记录在一张映射表 `migration_id_mapping` 中**，逻辑唯一键为 `source_system + source_table + source_id`（计划 T3-03）。计划 §9 规定迁移元数据放在**独立的迁移 schema**（共 7 张表，映射表是其中之一）；这个 schema 建在哪个实例、由谁授权创建，需要用户决定（Q-023）。
6. **租户**：A 没有租户概念；建议全部数据迁入租户 1（与目标库现有数据同租户），但必须由用户明确确认（Q-016）。用受控 SQL 导入时 `tenant_id` 必须显式写入，漏写会落到租户 0 而不可见（`B07` §6）。

## 2. 两边的 id 现状（2026-11-30 23:58 只读查询）

| 来源表（A） | A 主键范围 | 目标表（B） | B 现有 id | B 自增游标 | 是否重叠 |
| --- | --- | --- | --- | --- | --- |
| `users` | 1～550 | `member_user` | 10001～10020 | 10021 | 否 |
| `user_address` | 1～122 | `member_address` | 10101～10110 | 10111 | 否 |
| `finance_water_integral` | 1～107 | `member_point_record` | 10201～10220 | 10221 | 否 |
| `user_account`（币种 1） | 1～1,170 | `pay_wallet` | 83001～83005 | 83006 | 否（钱包由 B 分配 id） |
| `finance_water_cash` | 1～893 | `pay_wallet_transaction` | 83101～83105 | 83106 | 否 |
| `user_relation`（`uid`） | 1～550 | `trade_brokerage_user` | 空 | 1 | 否（主键即会员 id） |
| `finance_earnings` | 1～427 | `trade_brokerage_record` | 空 | 1 | **否，但游标需抬高** |
| `finance_withdraw` | 1～80 | `trade_brokerage_withdraw` | 空 | 1 | **否，但游标需抬高** |
| `mall_goods` | 1～95 | `product_spu` | 20001～20030 | 20031 | 否 |
| `mall_goods_sku` | 1～95 | `product_sku` | 30001～30060 | 30061 | 否 |
| `mall_category` | 1～73 | `product_category` | 1001～1010 | 1011 | 否 |
| `mall_brand` | 1～19 | `product_brand` | 1101～1103 | 1104 | 否 |
| `mall_goods_history` | 1～1,554 | `product_browse_history` | 51001～51010 | 51011 | 否 |
| `mall_goods_comment` | 1 | `product_comment` | 40001～40010 | 40011 | 否 |
| `mall_goods_collect`（无主键） | 逻辑键 `(uid, goods_id)` | `product_favorite` | 50001～50010 | 50011 | —（B 分配 id） |
| `mall_cart` | 1～80 | `trade_cart` | 72001～72005 | 72006 | 否 |
| `picture` | 1～30 | `promotion_banner` | 空 | 1 | **否，但游标需抬高** |
| `article` / `article_type` | 1～56 / 1～15 | `promotion_article` / `_category` | 空 / 空 | 1 / 1 | **否，但游标需抬高** |
| `file` | 1～585 | `infra_file` | 空 | 2331 | 否（游标已高于 A 的最大 id） |
| `mall_order` | 1～261 | `trade_order` | 70001～70030 | 70031 | 否 |
| `mall_order_goods` | 1～567 | `trade_order_item` | 71001～71060 | 71061 | 否 |
| `mall_ship_info`（无主键） | 逻辑键 `(ship_id, order_goods_id)` | `trade_order_log` | 空 | 1 | —（B 分配 id） |
| `mall_return_apply` | 1～14 | `trade_after_sale` | 空 | 1 | **否，但游标需抬高** |
| `mall_return_audit` / `mall_return_log` | 1～27 / 49～60 | `trade_after_sale_log` | 空 | 1 | —（B 分配 id） |
| `pay_record` | 1～530 | `pay_order` | 80001～80030 | 80031 | 否 |
| `pay_refund_record` | 4～47 | `pay_refund` | 82001～82002 | 82003 | 否 |

目标库的测试数据刻意使用了高位 id 段（会员 10001 起、商品 20001 起、订单 70001 起），因此**无论 Q-005 决定清理还是保留测试数据，保留 A 的主键都不会与现有数据撞号**。

## 3. 方案比较

| 方案 | 做法 | 优点 | 代价与风险 |
| --- | --- | --- | --- |
| 甲（建议）保留来源主键 | 主实体沿用 A 的 id；导入后抬高相关表的自增游标 | `users.id` 等 59 张表引用的 id 不需要改写；推荐树路径串、IM 账号标识（`Q-013`）不用处理；重跑时用主键就能判断是否已迁移；对账最直接 | 需要逐条插入或受控 SQL；必须在导入后抬高游标（§6）；空表要特别处理 |
| 乙 由 B 重新分配 id | 所有主实体由 B 自增；用映射表换键，并改写所有外键与文本内嵌的 id | 完全走 B 的常规路径（批量插入） | 换键面大、易漏：订单、明细、支付、退款、售后、日志都要换；推荐树路径串 `re_path` 需要逐段改写；数据量虽小，但出错的点多 |
| 丙 混合：只保留用户 id，其余由 B 分配 | 用户 id 不变，其它实体重新编号 | 减少一部分换键 | 商品、订单等仍需要映射与换键，两套规则并存，复杂度最高 |

建议甲。它是三个方案里可逆性最好的：如果评审后决定改用乙，映射表的结构不变，只是 `target_id` 不再等于 `source_id`。

## 4. 逐表的 id 规则

| 目标表 | id 规则 | 映射表的 `source_id` | 说明 |
| --- | --- | --- | --- |
| `member_user` | = `users.id` | `users.id` | |
| `member_address` | = `user_address.id` | `user_address.id` | |
| `product_category` | = `mall_category.id` | `mall_category.id` | 只迁一、二级（31 行） |
| `product_brand` | = `mall_brand.id` | `mall_brand.id` | |
| `product_spu` | = `mall_goods.id` | `mall_goods.id` | 合并进来的描述、类目绑定、轮播图不单独建映射 |
| `product_sku` | = `mall_goods_sku.id` | `mall_goods_sku.id` | |
| `product_comment` | = `mall_goods_comment.id` | `mall_goods_comment.id` | |
| `product_browse_history` | = `mall_goods_history.id` | `mall_goods_history.id` | 待确认是否迁移 |
| `trade_order` | = `mall_order.id` | `mall_order.id` | 发货信息合并进来，不单独建映射 |
| `trade_order_item` | = `mall_order_goods.id` | `mall_order_goods.id` | |
| `trade_after_sale` | = `mall_return_apply.id` | `mall_return_apply.id` | 售后商品行合并进来 |
| `pay_order` | = `pay_record.id` | `pay_record.id` | 方案甲「逐条保留」；若选「合并为一张」则只有主单保留 id |
| `pay_refund` | = `pay_refund_record.id` | `pay_refund_record.id` | |
| `trade_cart` | = `mall_cart.id` | `mall_cart.id` | 待确认 |
| `promotion_banner` / `promotion_article` / `_category` | = `picture.id` / `article.id` / `article_type.id` | 同名 | 可选 |
| `infra_file` | = `file.id` | `file.id` | 可选 |
| `trade_brokerage_user` | = 会员 id | `user_relation.uid` | 取决于 Q-004 |
| `trade_brokerage_record` / `_withdraw` | = `finance_earnings.id` / `finance_withdraw.id` | 同名 | 取决于 Q-004 |
| `pay_wallet` | B 分配 | `user_account.id` + `:1`（币种 1） | 每个会员一个钱包 |
| `member_user.point` | （列） | `user_account.id` + `:2`（币种 2） | 拆分的另一支，不产生新行 |
| `pay_wallet_transaction` | 期初：B 分配；全量：= `finance_water_cash.id` | 期初用 `users.id` + `:opening`；全量用流水 id | 取决于 Q-018 |
| `member_point_record` | 期初：B 分配；全量：= `finance_water_integral.id` | 同上 | 取决于 Q-018 |
| `trade_order_log` | B 分配 | `mall_ship_info`：`ship_id` + `:` + `order_goods_id`；结构说明：`mall_order.id` + `:structure` | 一个来源对应多类日志时，在 `source_id` 后加类型后缀 |
| `trade_after_sale_log` | B 分配 | `mall_return_audit.id` 或 `mall_return_log.id`（`source_table` 区分） | 两张来源表合并 |
| `product_favorite` | B 分配 | `mall_goods_collect`：`uid` + `:` + `goods_id` | 来源表无主键 |
| `trade_delivery_express` | 按名称匹配；缺失时 B 分配 | `mall_express.id`（仅补齐的行） | 字典表 |
| `pay_channel` | B 分配 | （不是来源数据） | 占位渠道，按渠道编码幂等 |

## 5. 映射表设计

计划 T3-03 要求：逻辑唯一键 `source_system + source_table + source_id`，保存来源表 / 主键、目标表 / 主键、迁移任务和时间；重跑复用映射，不能重复创建业务记录。

```sql
-- 设计稿，未在任何数据库上执行
CREATE TABLE migration_id_mapping (
  id            BIGINT       NOT NULL AUTO_INCREMENT,
  source_system VARCHAR(32)  NOT NULL COMMENT '来源系统标识，本项目固定为 A_MALL',
  source_table  VARCHAR(64)  NOT NULL COMMENT '来源表名',
  source_id     VARCHAR(64)  NOT NULL COMMENT '来源主键；无主键或拆分的表用逻辑键',
  target_system VARCHAR(32)  NOT NULL COMMENT '目标系统标识，本项目固定为 B_MALL',
  target_table  VARCHAR(64)  NOT NULL COMMENT '目标表名',
  target_id     BIGINT       NOT NULL COMMENT '目标主键',
  task_id       VARCHAR(32)  NOT NULL COMMENT '迁移任务编号',
  task_time     DATETIME     NOT NULL COMMENT '写入时间',
  PRIMARY KEY (id),
  UNIQUE KEY uk_source (source_system, source_table, source_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COMMENT = '迁移 ID 映射';
```

| 要点 | 说明 |
| --- | --- |
| `source_system` | 固定值 `A_MALL`。目标库 `qdp-pro` 里已有的测试数据不是从 A 迁来的，不进入映射表 |
| 拆分的表 | `user_account` 一行拆到两个目标：`source_id` 写成 `主键:币种`（如 `12:1`），保证逻辑唯一键不重复 |
| 无主键的表 | `mall_goods_collect`、`mall_ship_info` 用唯一索引或主键组合成逻辑键（见 §4） |
| 写入顺序 | 先写业务行，再写映射行，二者在同一事务内；重跑时先查映射，命中则跳过 |
| 数据量 | 必要范围内约 1 万行映射，全部纳入也不到 2.2 万行 |
| 存放位置 | 按计划 §9：放在独立的迁移 schema（与 `migration_task`、`migration_checkpoint`、`migration_error_record` 等共 7 张表），不放进 `qdp-pro`、不给 B 业务表加迁移字段；schema 建在哪个实例见 Q-023。其余 6 张表的设计属于阶段 4 的 `D03` |

## 6. 自增游标

导入完成后，对每张写入过保留 id 的目标表执行 `ALTER TABLE … AUTO_INCREMENT = n`，`n` = max(现有游标, 写入的最大 id + 1)。

| 目标表 | 导入后的游标（按当前数据） | 是否需要变更 |
| --- | --- | --- |
| `member_user` | 10021 | 否（A 最大 id 550，低于现有游标） |
| `member_address`、`product_*`、`trade_order`、`trade_order_item`、`trade_cart`、`pay_order`、`pay_refund`、`pay_*` | 现有游标 | 否（都高于 A 的最大 id） |
| `product_category`、`product_brand` | 1011、1104 | 否（A 最大 id 73、19） |
| `trade_after_sale` | 15 | **是**（空表，游标为 1；A 最大 id 14） |
| `trade_brokerage_user`、`trade_brokerage_record`、`trade_brokerage_withdraw` | 551、428、81 | **是**（取决于 Q-004） |
| `promotion_banner`、`promotion_article`、`promotion_article_category` | 31、57、16 | **是**（可选项） |
| `infra_file` | 2331 | 否（已高于 A 的最大 id 585） |

这是对生产库的 DDL，必须列入阶段 7 的授权清单；执行后用 `information_schema.TABLES.AUTO_INCREMENT` 核对。对在线业务的影响已查 MySQL 8.4 官方文档（2026-12-01，Online DDL Operations 中「Changing the auto-increment value」一行）：Instant = No、In Place = Yes、Rebuilds Table = No、Permits Concurrent DML = Yes，说明为「修改的是内存中的值，不是数据文件」；文档给出的写法是 `ALTER TABLE t AUTO_INCREMENT = n, ALGORITHM = INPLACE, LOCK = NONE`。因此抬高游标可以在线执行、不重建表、允许并发读写；仍需在隔离环境演练一次确认实际耗时。来源：https://dev.mysql.com/doc/refman/8.4/en/innodb-online-ddl-operations.html如果将来 A 有新增数据需要再次迁移，A 的新 id 会从当前最大值继续增长，与 B 的新数据不冲突（B 在高位段）。

## 7. 文本内嵌的 id

| 位置 | 内容 | 处理 |
| --- | --- | --- |
| `user_relation.re_path` | 以逗号分隔的祖先 `uid` 路径串 | 仅在迁移分销域时涉及；保留用户 id 则无需改写（Q-004、Q-013） |
| `region.belong_uid` | 行政区归属用户 | 不迁移 |
| IM 账号 | 以 `users.id` 字符串为标识（`parts/P06` §7） | B 的 IM 模块是独立体系，A 的 IM 关系不迁移；用户 id 保留为日后对接留出可能 |
| `pay_record.from_id` | 订单的 `merge_order_no`（不是 id） | 迁移时换成 `trade_order.id`；`merge_order_no` 写进支付单的 `body` 备查（`C03` §4） |
| `finance_water_*.from_id` | 来源单据的字符串编号 | 只在迁移全量流水时涉及；无法对应 B 业务单的写空（Q-018） |
| `product_sku.properties`（B） | 内嵌属性名与属性值的 id | 单规格统一写 B 的「默认」属性（id 为 0），不含 A 的 id |
| `member_user.mark`（B） | — | 写入 A 的用户名（`U` + 7 位数字），保留人工追溯线索 |

## 8. 租户归属（T3-07）

| 事项 | 结论 / 建议 |
| --- | --- |
| 一个还是多个租户 | 建议一个：租户 1（系统租户，到期 2099 年）。A 没有租户概念，所有数据属于同一家商城 |
| 平台级与租户级的边界 | 平台级（不带 `tenant_id`、无需填写）：`infra_file`、`infra_file_config`、字典、菜单、租户。租户级（必须显式写 `tenant_id = 1`）：会员、地址、积分记录、商品、类目、品牌、交易、售后、支付、钱包、营销的全部表（`B07` §5） |
| 用户与租户的关系 | B 的会员属于租户（`member_user.tenant_id`）；同一手机号在不同租户可以各有一个会员。A 的用户全部进入租户 1 |
| 业务记录的租户归属 | 所有租户级表的每一行写 `tenant_id = 1`，包括通常由拦截器自动补列的插入 |
| 缺失租户的数据 | 用受控 SQL 漏写 `tenant_id` 的行会落到 0，在 B 中对任何人都不可见。迁移后校验必须包含「`tenant_id = 1` 的行数 = 写入行数」 |
| 商户匹配 | A 的 261 单全部属于 `shop_id = 1`、`store_id = 1`（默认值）；B 当前按单租户运行、没有店铺模型，不需要匹配 |
| 过期租户 | 租户 121、122、165 已过期；租户 118、119、120 只有后台用户、没有租户记录。迁移数据不得落入这些租户 |
| 不写入默认租户的约束 | 计划要求「不得擅自写入默认租户」：租户 1 是 B 的默认租户，**必须由用户在 Q-016 明确确认后才能写入** |

## 9. 重跑与幂等

| 场景 | 处理 |
| --- | --- |
| 同一批数据重跑 | 每行写入前查映射表；命中则比对目标行的关键字段，一致则跳过，不一致则记入失败记录、不覆盖 |
| 部分失败后重跑 | 未写入映射的行会被重新处理；已写入的不会重复 |
| 新增数据增量迁移 | A 的新行 id 大于上次的最大 id，按同样规则处理 |
| B 分配 id 的记录 | 用业务唯一键代替主键做幂等（见 §4 的 `source_id` 列） |

## 10. 待确认

| 编号 | 事项 | 建议 |
| --- | --- | --- |
| Q-013 | 用户 id 是否保持不变 | 保持（方案甲） |
| Q-016 | 迁入哪个租户 | 租户 1，需用户明确确认 |
| Q-023 | 迁移元数据的独立 schema 建在哪个实例 | 独立实例（与 Q-006 的隔离测试环境一并规划） |

## 11. 依据

| 内容 | 位置 |
| --- | --- |
| 来源表主键与索引 | `A02`；`C01` §2 |
| 目标表主键与自增游标 | `B02`；`B09` §8；2026-11-30 23:58 只读查询 |
| 引用 `uid` 的表与文本内嵌 id | `A04`；`parts/P05` §3、§7.5；`parts/P06` §7 |
| 批量插入不带主键列的源码证据 | `B05` §3 |
| 租户机制 | `B07` §2～§6 |
