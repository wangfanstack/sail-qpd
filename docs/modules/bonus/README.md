# bonus 模块（会员权益分销奖金）

> 阶段状态：**阶段 1（领域模型、数据库与配置基础）已实现**；订单快照写入、奖金计算与入账、解冻、业务周与市场轮换、周结算、风控审批按 `docs/AI可执行研发计划.md` 的阶段 2–9 逐步建设。
> 需求基线：`docs/会员权益分销奖金需求文档.docx`（V1.7）；设计与决策：`docs/architecture-proposal.md`、`docs/business-open-questions.md`。
> 数据库脚本：`script/sql/bonus/`（已纳入版本库，说明见其中 `README.md`）。

## 1. 模块概述

奖金账务域，独立于商城交易（trade）模块。覆盖会员推荐关系读取、奖金身份事件、商品 PV 与规则版本、订单支付快照、四类奖金（直推 30% / 55%、增量 25%、平级 40%、帮扶 20%）的计算、只追加账本、业务周与市场轮换、周结算、风控与审批。

Maven 坐标 `cn.sailstack:yudao-module-bonus`，包 `cn.sailstack.module.bonus`，错误码段 `1_020_xxx_xxx`。

## 2. 核心功能点

| 域 | 能力 | 状态 |
| --- | --- | --- |
| 配置 | 商品奖金规则版本（单品 PV、是否尊享礼包、参与直推 / 增量 / 市场业绩） | 已实现（新增版本、查询、分页 + 审计） |
| 配置 | PV 兑人民币换算率版本 | 已实现 |
| 配置 | 奖金规则版本（五档比例 + 算法版本） | 已实现 |
| 计算 | `BonusCalculator` 纯函数：PV、单笔奖金、派生奖金、帮扶均分、比例选择、增量奖资格 | 已实现并测试 |
| 账务保护 | 只追加表拦截器：账本流水、快照、身份事件、配置版本、审计日志禁止更新 / 删除 | 已实现并测试 |
| 账务保护 | 数据库唯一键：订单快照一单一份、幂等键、增量佣金一单一条（生成列） | 已实现并测试 |
| 身份 | 会员奖金身份表、身份事件表 | 表与 DO / Mapper 已建；授予、晋升逻辑在阶段 2 |
| 快照 | 订单支付快照头与明细快照 | 表与 DO / Mapper 已建；写入在阶段 3 |
| 账本 | 计算记录、账本流水、四桶账户 | 表与 DO / Mapper 已建；入账在阶段 3 |
| 业务周 / 市场 / 结算 / 风控 | — | 阶段 4–7 |

## 3. 目录结构

```
cn.sailstack.module.bonus
├── controller/admin/config/      管理端配置接口（商品奖金规则 / PV 换算率 / 奖金规则版本）+ vo/
├── convert/config/               BonusConfigConvert（MapStruct）
├── service/
│   ├── calculation/              BonusCalculator（纯函数，无 Spring 依赖）
│   ├── config/                   三个配置版本 Service
│   └── log/                      BonusOperationLogService（审计日志）
├── dal/
│   ├── dataobject/{identity,config,snapshot,ledger,log}
│   └── mysql/{identity,config,snapshot,ledger,log}
├── enums/                        ErrorCodeConstants、身份 / 事件 / 奖金类型 / 状态 / 流水类型等枚举
└── framework/
    ├── config/BonusProperties    yudao.bonus.*：开关、影子模式、业务时区
    ├── mybatis/                  只追加保护拦截器及其注册
    └── web/                      API 分组（bonus）
```

## 4. API 索引

| 文档 | 内容 |
| --- | --- |
| [api-config.md](api-config.md) | `/admin-api/bonus/product-rule/*`、`/bonus/exchange-rate/*`、`/bonus/rule-version/*` |

## 5. 数据模型概览

| 表 | 用途 | 写入约束 |
| --- | --- | --- |
| `bonus_member_identity` | 会员当前奖金身份（普通 / 分销员 / 老板） | 可更新 |
| `bonus_identity_event` | 身份事件（授予、晋升、撤销） | 只追加 |
| `bonus_product_rule_version` | 商品 PV 与参与开关的版本 | 只追加 |
| `bonus_exchange_rate_version` | PV 兑人民币换算率的版本 | 只追加 |
| `bonus_rule_version` | 奖金比例与算法版本的版本 | 只追加 |
| `bonus_order_snapshot` | 订单支付时锁定的计奖输入 | 只追加、不可变 |
| `bonus_order_item_snapshot` | 明细 PV 与参与开关 | 只追加、不可变 |
| `bonus_calculation_record` | 奖金计算记录（解释为什么产生） | 金额不可变，仅状态流转 |
| `bonus_ledger_entry` | 账本流水（钱怎么变） | 只追加 |
| `bonus_account` | 四桶余额（冻结 / 可结算 / 已发放 / 待追回） | 与流水同事务更新 |
| `bonus_operation_log` | 后台操作审计日志 | 只追加 |

详见 [data-model.md](data-model.md)。

## 6. 设计模式

- **拦截器保护不可变数据**：`BonusAppendOnlyInnerInterceptor` 挂在 MyBatis-Plus 更新钩子上，对只追加表的 UPDATE / DELETE 直接抛错，见 [code-patterns.md](code-patterns.md) §1。
- **版本化配置**：配置只新增版本、不覆盖历史；订单支付时锁定当时适用的版本，历史订单不随配置变化而改变。
- **数据库层唯一约束**：幂等键与账务键全部落唯一索引；增量佣金「一单一条」用生成列实现，见 [code-patterns.md](code-patterns.md) §3。
- **纯函数计算**：`BonusCalculator` 不依赖 Spring 与存储，便于对精度边界做穷举式单测。

## 7. 依赖关系

- 依赖：`yudao-module-system`、`yudao-module-member`（`MemberReferralApi`）、`yudao-module-product`（`ProductSkuApi` / `ProductSpuApi`，用于校验 PV 配置的商品）。
- **不依赖** `yudao-module-trade`：订单事件由 trade 经 `yudao-module-trade-api` 中的事件类传递（阶段 3 实现），trade 不依赖 bonus，无循环依赖。
- 被依赖：无（由 `yudao-server` 装配）。

## 8. 踩坑点

见 [pitfalls.md](pitfalls.md)：H2 测试建表的四处差异、全局懒加载下拦截器的注册、异常在 MyBatis 层的包装等。
