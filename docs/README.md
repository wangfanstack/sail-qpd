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
| **pay** | 支付 | 订单、退款、钱包、转账、渠道、通知、APP 端支付 | 已构建，未引入 | 9 | 13 | [pay/](modules/pay/README.md) |
| **member** | 会员 | 用户、等级、积分、签到、地址、标签、APP 端接口 | 已构建，未引入 | 9 | 13 | [member/](modules/member/README.md) |
| **mall** | 商城 | 商品(SPU/SKU)、订单、促销、客服、装修、统计 | 已构建，未引入 | 28 | 32 | [mall/](modules/mall/README.md) |
| **ai** | AI | 对话、图像、模型、知识库、音乐、写作、请求日志、思考档位、Token 用量统计 | 已构建，未引入 | 9 | 13 | [ai/](modules/ai/README.md) |
| **im** | 即时通讯 | 单聊、群聊、消息收发、撤回、已读、RTC 通话、表情、频道 | 已构建，未引入 | 7 | 11 | [im/](modules/im/README.md) |
| **ai1** | AI Agent (Spring AI) | Agent 编排、流式会话、知识库 RAG、MCP、SKILL、长期记忆、工作台统计 | 已构建，未引入 | 8 | 12 | [ai1/](modules/ai1/README.md) |

**合计: 8 个模块 / 124 个文档文件**

> 状态说明：「已引入」指 `yudao-server/pom.xml` 已依赖该模块；「已构建，未引入」指模块在根 `pom.xml` 中参与构建、代码在仓库中，但 `yudao-server` 尚未依赖，使用前需先在 `yudao-server/pom.xml` 中引入。

## 模块依赖关系

```
system (系统管理) ← 几乎所有模块都依赖
  │
  ├── infra (基础设施) ← system 及大部分模块
  │
  ├── pay (支付) ← mall
  │   └── 依赖: system (用户/租户)
  │
  ├── member (会员) ← mall
  │   └── 依赖: system (用户), infra (文件)
  │
  ├── mall (商城)
  │   └── 依赖: system, member, pay, infra + 内部子模块 (product/trade/promotion/statistics)
  │
  ├── ai (AI)
  │   └── 依赖: system (用户), infra (文件), Spring AI
  │
  ├── im (即时通讯)
  │   └── 依赖: system (用户), infra (文件)
  │
  └── ai1 (AI Agent-Spring AI)
      └── 依赖: system (用户), infra (文件), Spring AI (OpenAI 兼容) + Milvus + MCP SDK
```

## 数据模型统计

| 模块 | 表数量 | 关键表 |
|-----|--------|--------|
| system | 18 | admin_user, system_role, system_menu, system_dept, system_tenant |
| infra | 11 | infra_file, infra_config, infra_job, infra_api_access_log |
| pay | 9 | pay_order, pay_refund, pay_wallet, pay_channel |
| member | 11 | member_user, member_level, member_point |
| mall | 12 | product_spu, product_sku, trade_order, promotion_coupon |
| ai | 14 | ai_model, ai_chat_message, ai_image, ai_knowledge |
| im | 16 | im_private_message, im_group, im_friend, im_channel, im_rtc_call |
| ai1 | 11 | ai1_agent, ai1_session, ai1_session_message, ai1_provider, ai1_model, ai1_knowledge_base |

## 已知偏差

- infra：`api-demo.md` 对应的示例 Controller 已不在仓库中；`download`（下载任务、下载日志）尚无对应文档。
- 其余模块文档生成于模块代码调整之前，接口细节以仓库代码为准。

## 维护方式

新增模块或对现有模块做较大调整后，按相同结构补充或更新对应模块文档，并同步更新本索引与 `CLAUDE.md` 的模块列表。
