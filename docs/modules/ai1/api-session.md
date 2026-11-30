# 会话与消息（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

会话按 Agent + 用户隔离，消息支持流式发送、停止与断线续传；生成任务经 Redis Stream 队列异步执行，SSE 只负责结果回放。

## 管理后台 - AI 会话（AiSessionController）

前缀 `/ai1/session`，共 7 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/session/delete-my` | — | 删除【我的】会话 |
| GET | `/ai1/session/get-my` | — | 获得【我的】会话 |
| GET | `/ai1/session/my-list` | — | 获得【我的】会话列表 |
| GET | `/ai1/session/page` | `ai1:session:query` | 获得会话分页 |
| POST | `/ai1/session/create-my` | — | 创建【我的】会话 |
| PUT | `/ai1/session/update-my` | — | 修改【我的】会话 |
| PUT | `/ai1/session/update-model-my` | — | 切换【我的】会话模型 |

## 管理后台 - AI 会话消息（AiSessionMessageController）

前缀 `/ai1/session/message`，共 6 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/session/message/my-list` | — | 获得【我的】会话消息列表 |
| GET | `/ai1/session/message/page` | `ai1:session:query-message` | 获得会话消息分页 |
| GET | `/ai1/session/message/list` | `ai1:session:query-message` | 获得会话消息列表 |
| POST | `/ai1/session/message/send-stream` | — | 发送消息（流式） |
| POST | `/ai1/session/message/resume-stream` | — | 断线续传（流式） |
| POST | `/ai1/session/message/stop-my` | — | 停止【我的】会话生成 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
