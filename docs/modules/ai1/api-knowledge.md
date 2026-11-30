# 知识库、文档与分段（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

知识库 → 文档 → 分段三层结构，支持解析、分段、向量化、全文索引、召回测试；向量检索按 `knowledgeId` 过滤，租户隔离依赖先查库再检索。

## 管理后台 - AI 知识库（AiKnowledgeController）

前缀 `/ai1/knowledge`，共 11 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/knowledge/delete-my` | — | 删除【我的】知识库 |
| GET | `/ai1/knowledge/my-page` | — | 获得【我的】知识库分页 |
| GET | `/ai1/knowledge/market-page` | — | 获得知识库市场分页 |
| GET | `/ai1/knowledge/simple-list` | — | 获得可用知识库的精简列表 |
| GET | `/ai1/knowledge/get` | — | 获得知识库 |
| GET | `/ai1/knowledge/page` | `ai1:knowledge:query` | 获取知识库分页（控制台） |
| POST | `/ai1/knowledge/create-my` | — | 创建【我的】知识库 |
| POST | `/ai1/knowledge/rebuild-index` | — | 重建【我的】知识库全文索引 |
| PUT | `/ai1/knowledge/update-my` | — | 更新【我的】知识库 |
| PUT | `/ai1/knowledge/update-search-config` | — | 保存检索配置 |
| PUT | `/ai1/knowledge/update-public-status` | `ai1:knowledge:update` | 上架、下架知识库市场 |

## 管理后台 - AI 知识库分段（AiKnowledgeChunkController）

前缀 `/ai1/knowledge/chunk`，共 9 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/knowledge/chunk/delete` | — | 删除分段 |
| GET | `/ai1/knowledge/chunk/get` | — | 获取分段详情 |
| GET | `/ai1/knowledge/chunk/page` | — | 获取分段分页 |
| POST | `/ai1/knowledge/chunk/create` | — | 创建分段 |
| POST | `/ai1/knowledge/chunk/split` | — | 分段预览 |
| POST | `/ai1/knowledge/chunk/split-estimate` | — | 智能分段调用预估 |
| POST | `/ai1/knowledge/chunk/search` | — | 召回测试 |
| PUT | `/ai1/knowledge/chunk/update` | — | 更新分段内容 |
| PUT | `/ai1/knowledge/chunk/update-status` | — | 启禁用分段 |

## 管理后台 - AI 知识库文档（AiKnowledgeDocumentController）

前缀 `/ai1/knowledge/document`，共 12 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/knowledge/document/delete` | — | 删除文档 |
| DELETE | `/ai1/knowledge/document/delete-list` | — | 批量删除文档 |
| GET | `/ai1/knowledge/document/page` | — | 获取文档分页 |
| GET | `/ai1/knowledge/document/get` | — | 获取文档详情 |
| GET | `/ai1/knowledge/document/get-process-list` | — | 获取文档处理进度列表 |
| GET | `/ai1/knowledge/document/preview` | — | 预览文档 |
| POST | `/ai1/knowledge/document/import-preview` | — | 导入预览 |
| POST | `/ai1/knowledge/document/create` | — | 新建文档（单个） |
| POST | `/ai1/knowledge/document/create-list` | — | 新建文档（多个） |
| POST | `/ai1/knowledge/document/rechunk` | — | 仅重切 |
| POST | `/ai1/knowledge/document/reprocess` | — | 重新处理 |
| PUT | `/ai1/knowledge/document/update` | — | 更新文档 |

## 管理后台 - AI 知识库文档图片（AiKnowledgeDocumentImageController）

前缀 `/ai1/knowledge/document-image`，共 1 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/knowledge/document-image/list` | — | 获得文档的图片列表 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
