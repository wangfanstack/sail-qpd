# 芋道源码模块文档索引

> 每个模块由独立子 agent 分析对应模块代码后提取知识，整理为 `docs/modules/` 下的模块文档（含 code-patterns.md 代码模式文档）。文档只覆盖仓库中实际存在的模块。

## 文档结构

每个模块文档包含：
- **README.md** — 模块概述、核心功能点、API 索引、数据模型概览、设计模式、依赖关系
- **api-{domain}.md** — 按业务域拆分的 API 详情（接口路径、参数、返回值、业务逻辑）
- **data-model.md** — 完整数据模型（表结构、字段定义、ER 关系）
- **code-patterns.md** — 模块代码模式文档
- **pitfalls.md** — 已知踩坑点和注意事项

## 模块索引

| 模块 | 说明 | 核心功能 | 状态 | API 域数 | 文件数 | 文档路径 |
|-----|------|---------|------|--------|--------|---------|
| **system** | 系统管理 | 用户、角色、权限、部门、租户、字典 | 已引入 | 14 | 18 | [system/](modules/system/README.md) |
| **infra** | 基础设施 | 文件、配置、定时任务、日志、代码生成 | 已引入 | 8 | 12 | [infra/](modules/infra/README.md) |
| **pay** | 支付 | 订单、退款、钱包、转账、渠道、通知、APP 端支付 | 已引入 | 9 | 13 | [pay/](modules/pay/README.md) |
| **member** | 会员 | 用户、等级、积分、签到、地址、标签、APP 端接口 | 已引入 | 9 | 13 | [member/](modules/member/README.md) |
| **mall** | 商城 | 商品(SPU/SKU)、订单、促销、客服、装修、统计 | 已引入 | 28 | 32 | [mall/](modules/mall/README.md) |
| **bonus** | 会员权益分销奖金 | 支付快照、直推/增量/平级/帮扶奖金、只追加账本、配置版本（阶段 1 已建模型与配置基础，其余按阶段建设） | 已引入 | 1 | 5 | [bonus/](modules/bonus/README.md) |
| **im** | 即时通讯 | 单聊、群聊、消息收发、撤回、已读、RTC 通话、表情、频道 | 已引入 | 7 | 11 | [im/](modules/im/README.md) |
| **ai1** | AI（Agent + 创作） | Agent 编排、模型供应商、知识库 RAG、MCP、SKILL、长期记忆、图像/视频/音乐/写作/PPT/语音/漫剧 | 已引入 | 12 | 12 | [ai1/](modules/ai1/README.md) |

**合计: 8 个模块 / 116 个文档文件**

> 以上模块均由 `yudao-server/pom.xml` 依赖。原 `yudao-module-ai` 已并入 `yudao-module-ai1-springai`，其历史文档归档于 `docs/_deprecated/ai/`，不再维护。
> `bonus` 的需求基线是 `docs/会员权益分销奖金需求文档.docx`（V1.7），执行计划是 `docs/AI可执行研发计划.md`，现状审计、架构方案与业务确认单见 `docs/implementation-audit.md`、`docs/architecture-proposal.md`、`docs/business-open-questions.md`；各阶段报告在 `docs/phase-reports/`（已有 [阶段 1 报告](phase-reports/phase-01-report.md)）。

## 模块依赖关系

```
system (系统管理) ← 几乎所有模块都依赖
  │
  ├── infra (基础设施) ← system 及大部分模块
  │
  ├── pay (支付) ← mall
  │   └── 依赖: system (用户/租户)
  │
  ├── member (会员) ← mall、bonus
  │   └── 依赖: system (用户), infra (文件)
  │
  ├── mall (商城)
  │   └── 依赖: system, member, pay, infra + 内部子模块 (product/trade/promotion/statistics)
  │
  ├── bonus (会员权益分销奖金)
  │   └── 依赖: system, member, product；不依赖 trade，订单事件经 trade-api 传递
  │
  ├── im (即时通讯)
  │   └── 依赖: system (用户), infra (文件)
  │
  └── ai1 (AI Agent + 创作)
      └── 依赖: system (用户), infra (文件), Spring AI
```

## 数据模型统计

| 模块 | 表数量 | 关键表 |
|-----|--------|--------|
| system | 18 | admin_user, system_role, system_menu, system_dept, system_tenant |
| infra | 11 | infra_file, infra_config, infra_job, infra_api_access_log |
| pay | 9 | pay_order, pay_refund, pay_wallet, pay_channel |
| member | 11 | member_user, member_level, member_point |
| mall | 12 | product_spu, product_sku, trade_order, promotion_coupon |
| bonus | 11 | bonus_order_snapshot, bonus_calculation_record, bonus_ledger_entry, bonus_account |
| im | 16 | im_private_message, im_group, im_friend, im_channel, im_rtc_call |
| ai1 | 37 | ai1_agent, ai1_session, ai1_model_provider, ai1_knowledge, ai1_image, ai1_ppt |

> 上表「表数量」列是早期统计值，与当前建表脚本不一致（实际：pay 14、mall 49、member 11 + `member_referral`、im 17、system 32 + infra 11），保留原值仅作历史参照；以 `script/sql/install/install-all.sql` 与 `script/sql/bonus/` 的脚本为准。

## 已知偏差

- infra：`api-demo.md` 对应的示例 Controller 已不在仓库中；`download`（下载任务、下载日志）尚无对应文档。
- ai1：文档已按合并后的 37 张表与 `/ai1/*` 接口重写；原 ai 模块文档归档于 `docs/_deprecated/ai/`，不再维护。
- 其余模块文档生成于模块代码调整之前，接口细节以仓库代码为准。

## 维护方式

新增模块或对现有模块做较大调整后，按相同结构补充或更新对应模块文档，并同步更新本索引与 `CLAUDE.md` 的模块列表。
