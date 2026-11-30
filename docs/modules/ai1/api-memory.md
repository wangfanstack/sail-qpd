# 长期记忆（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

按 Agent + 用户维护 Markdown 记忆与归档水位线；个人端可修改 / 清空，管理端可分页、批量删除。

## 管理后台 - AI 长期记忆（AiAgentMemoryController）

前缀 `/ai1/agent/memory`，共 8 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/agent/memory/clear-my` | — | 清空【我的】长期记忆 |
| DELETE | `/ai1/agent/memory/delete` | `ai1:memory:delete` | 删除长期记忆 |
| DELETE | `/ai1/agent/memory/delete-list` | `ai1:memory:delete` | 批量删除长期记忆 |
| GET | `/ai1/agent/memory/get-my` | — | 获得【我的】长期记忆 |
| GET | `/ai1/agent/memory/get` | `ai1:memory:query` | 获得长期记忆 |
| GET | `/ai1/agent/memory/page` | `ai1:memory:query` | 获得长期记忆分页 |
| PUT | `/ai1/agent/memory/update-my` | — | 修改【我的】长期记忆 |
| PUT | `/ai1/agent/memory/update` | `ai1:memory:update` | 更新长期记忆 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
