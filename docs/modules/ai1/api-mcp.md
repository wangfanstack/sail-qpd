# MCP 服务（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

维护远程 Streamable HTTP / 本地 stdio 两种 MCP 连接配置，提供连通测试；运行时由 `AiMcpToolProvider` 桥接为 Spring AI 工具。

## 管理后台 - AI MCP（AiMcpController）

前缀 `/ai1/mcp`，共 11 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/mcp/delete-my` | `ai1:mcp:delete` | 删除【我的】MCP |
| GET | `/ai1/mcp/my-page` | — | 获得【我的】MCP 分页 |
| GET | `/ai1/mcp/get-my` | — | 获得【我的】MCP |
| GET | `/ai1/mcp/simple-list` | — | 获得可用 MCP 精简列表 |
| GET | `/ai1/mcp/market-page` | — | 获得 MCP 市场分页 |
| GET | `/ai1/mcp/get` | `ai1:mcp:query` | 获得 MCP |
| GET | `/ai1/mcp/page` | `ai1:mcp:query` | 获得 MCP 分页 |
| POST | `/ai1/mcp/create-my` | `ai1:mcp:create` | 创建【我的】MCP |
| POST | `/ai1/mcp/test-connect` | `ai1:mcp:update` | 按表单连接配置测试 MCP 连通 |
| PUT | `/ai1/mcp/update-my` | `ai1:mcp:update` | 更新【我的】MCP |
| PUT | `/ai1/mcp/update-public-status` | `ai1:mcp:public` | 公开、不公开 MCP 到市场 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
