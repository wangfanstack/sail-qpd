# 模型供应商、模型与工具（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

供应商维护 OpenAI 兼容端点、密钥与自定义 Header；模型分对话 / 嵌入 / 图像 / 重排 / OCR / TTS / ASR 等类型；工具是 Function Calling 的配置载体。

## 管理后台 - AI 模型供应商（AiModelProviderController）

前缀 `/ai1/model-provider`，共 9 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/model-provider/delete` | `ai1:model-provider:delete` | 删除模型供应商 |
| GET | `/ai1/model-provider/get` | `ai1:model-provider:query` | 获得模型供应商 |
| GET | `/ai1/model-provider/page` | `ai1:model-provider:query` | 获得模型供应商分页 |
| GET | `/ai1/model-provider/simple-list` | — | 获得模型供应商精简列表 |
| GET | `/ai1/model-provider/remote-model-list` | `ai1:model-provider:update` | 获得模型供应商的远程模型列表 |
| POST | `/ai1/model-provider/create` | `ai1:model-provider:create` | 创建模型供应商 |
| POST | `/ai1/model-provider/test` | `ai1:model-provider:update` | 测试模型供应商连通性 |
| POST | `/ai1/model-provider/import-model-list` | `ai1:model:create` | 导入远程模型 |
| PUT | `/ai1/model-provider/update` | `ai1:model-provider:update` | 更新模型供应商 |

## 管理后台 - AI 模型（AiModelController）

前缀 `/ai1/model`，共 7 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/model/delete` | `ai1:model:delete` | 删除模型 |
| GET | `/ai1/model/get` | `ai1:model:query` | 获得模型 |
| GET | `/ai1/model/page` | `ai1:model:query` | 获得模型分页 |
| GET | `/ai1/model/simple-list` | — | 获得模型列表 |
| POST | `/ai1/model/create` | `ai1:model:create` | 创建模型 |
| POST | `/ai1/model/test` | `ai1:model:update` | 验证模型 |
| PUT | `/ai1/model/update` | `ai1:model:update` | 更新模型 |

## 管理后台 - AI 工具（AiToolController）

前缀 `/ai1/tool`，共 6 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/tool/delete` | `ai1:tool:delete` | 删除工具 |
| GET | `/ai1/tool/get` | `ai1:tool:query` | 获得工具 |
| GET | `/ai1/tool/page` | `ai1:tool:query` | 获得工具分页 |
| GET | `/ai1/tool/simple-list` | — | 获得工具列表 |
| POST | `/ai1/tool/create` | `ai1:tool:create` | 创建工具 |
| PUT | `/ai1/tool/update` | `ai1:tool:update` | 更新工具 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
