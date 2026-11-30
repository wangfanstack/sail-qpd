# Agent 编排（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

`AiAgentDO`（`ai1_agent`）把对话模型、系统指令、知识库 / MCP / SKILL 绑定、长期记忆开关与状态聚合为可执行智能体；支持草稿生成、我的 Agent 与市场上下架。

## 管理后台 - AI Agent（AiAgentController）

前缀 `/ai1/agent`，共 12 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/agent/delete-my` | — | 删除【我的】Agent |
| GET | `/ai1/agent/my-page` | — | 获得【我的】Agent 分页 |
| GET | `/ai1/agent/get-my` | — | 获得【我的】Agent |
| GET | `/ai1/agent/market-page` | — | 获得 Agent 市场分页 |
| GET | `/ai1/agent/simple-list` | — | 获得可用 Agent 精简列表 |
| GET | `/ai1/agent/page` | `ai1:agent:query` | 获得 Agent 分页 |
| GET | `/ai1/agent/admin-simple-list` | `ai1:agent:query` | 获得 Agent 精简列表（控制台） |
| POST | `/ai1/agent/create-my` | — | 创建【我的】Agent |
| POST | `/ai1/agent/generate-draft` | — | 根据描述生成 Agent 草稿 |
| PUT | `/ai1/agent/update-my` | — | 更新【我的】Agent |
| PUT | `/ai1/agent/update-status` | `ai1:agent:update` | 修改 Agent 状态 |
| PUT | `/ai1/agent/update-public-status` | `ai1:agent:update` | 上架、下架 Agent 市场 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
