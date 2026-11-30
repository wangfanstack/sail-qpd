# AI 模块接口参考（ai1）

> 由 `yudao-module-ai1-springai` 的 Controller 生成，共 296 个端点、32 个控制器；权限标识已去掉 `@ss.hasPermission` 包装。
> 合并后原 `/ai/*` 接口统一迁移为 `/ai1/*`；旧 `ai` 模块接口不再单独存在。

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

## 管理后台 - AI PPT 生成（AiPptController）

前缀 `/ai1/ppt`，共 12 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/ppt/delete-my` | — | 删除【我的】PPT |
| DELETE | `/ai1/ppt/delete` | `ai1:ppt:delete` | 删除 PPT |
| GET | `/ai1/ppt/my-page` | — | 获得【我的】PPT 分页 |
| GET | `/ai1/ppt/get-my` | — | 获得【我的】PPT |
| GET | `/ai1/ppt/export-my` | — | 导出【我的】PPT |
| GET | `/ai1/ppt/page` | `ai1:ppt:query` | 获得 PPT 分页 |
| GET | `/ai1/ppt/get` | `ai1:ppt:query` | 获得 PPT |
| GET | `/ai1/ppt/export` | `ai1:ppt:query` | 导出 PPT |
| POST | `/ai1/ppt/generate` | — | 生成 PPT |
| POST | `/ai1/ppt/resume-my` | — | 继续生成【我的】PPT |
| POST | `/ai1/ppt/redraw-slide-my` | — | 重绘【我的】PPT 的一页 |
| PUT | `/ai1/ppt/update-slide-image-my` | — | 切换【我的】PPT 一页的图片版本 |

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

## 管理后台 - AI 写作翻译（AiWriteController）

前缀 `/ai1/write`，共 4 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/write/delete` | `ai1:write:delete` | 删除写作 |
| GET | `/ai1/write/get` | `ai1:write:query` | 获得写作 |
| GET | `/ai1/write/page` | `ai1:write:query` | 获得写作分页 |
| POST | `/ai1/write/generate-stream` | — | 写作生成（流式） |

## 管理后台 - AI 图片生成（AiImageController）

前缀 `/ai1/image`，共 18 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/image/delete-my` | — | 【Midjourney】生成图片 |
| DELETE | `/ai1/image/delete` | `ai1:image:delete` | 删除绘画 |
| GET | `/ai1/image/my-page` | — | 获取【我的】绘图分页 |
| GET | `/ai1/image/market-page` | — | 获取图片市场分页 |
| GET | `/ai1/image/market-detail` | — | 获取图片市场详情 |
| GET | `/ai1/image/get-my` | — | 获取【我的】绘图记录 |
| GET | `/ai1/image/my-list-by-ids` | — | 获取【我的】绘图记录列表 |
| GET | `/ai1/image/page` | `ai1:image:query` | 获得绘画分页 |
| GET | `/ai1/image/get` | `ai1:image:query` | 获得绘画 |
| POST | `/ai1/image/draw` | — | 生成专业绘画指令 |
| POST | `/ai1/image/optimize-prompt` | — | 删除【我的】绘画记录 |
| POST | `/ai1/image/midjourney/imagine` | — | 【Midjourney】融图 |
| POST | `/ai1/image/midjourney/blend` | — | 【Midjourney】换脸 |
| POST | `/ai1/image/midjourney/swap-face` | — | 【Midjourney】通知图片进展 |
| POST | `/ai1/image/midjourney/notify` | — | 【Midjourney】Action 操作（二次生成图片） |
| POST | `/ai1/image/midjourney/action` | — | 【Midjourney】局部重绘 |
| POST | `/ai1/image/midjourney/modal` | — | — |
| PUT | `/ai1/image/update` | `ai1:image:update` | 更新绘画 |

## 管理后台 - AI 工作流（AiWorkflowController）

前缀 `/ai1/workflow`，共 6 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/workflow/delete` | `ai1:workflow:delete` | 删除 AI 工作流 |
| GET | `/ai1/workflow/get` | `ai1:workflow:query` | 获得 AI 工作流 |
| GET | `/ai1/workflow/page` | `ai1:workflow:query` | 获得 AI 工作流分页 |
| POST | `/ai1/workflow/create` | `ai1:workflow:create` | 创建 AI 工作流 |
| POST | `/ai1/workflow/test` | `ai1:workflow:test` | 测试 AI 工作流 |
| PUT | `/ai1/workflow/update` | `ai1:workflow:update` | 更新 AI 工作流 |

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

## 管理后台 - AI 思维导图（AiMindMapController）

前缀 `/ai1/mind-map`，共 4 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/mind-map/delete` | `ai1:mind-map:delete` | 删除思维导图 |
| GET | `/ai1/mind-map/get` | `ai1:mind-map:query` | 获得思维导图 |
| GET | `/ai1/mind-map/page` | `ai1:mind-map:query` | 获得思维导图分页 |
| POST | `/ai1/mind-map/generate-stream` | — | 导图生成（流式） |

## 管理后台 - AI 技能（AiSkillController）

前缀 `/ai1/skill`，共 12 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/skill/delete-my` | `ai1:skill:delete` | 删除【我的】技能 |
| GET | `/ai1/skill/my-page` | — | 获得【我的】技能分页 |
| GET | `/ai1/skill/market-page` | — | 获得技能市场分页 |
| GET | `/ai1/skill/simple-list` | — | 获得可用技能精简列表 |
| GET | `/ai1/skill/get` | — | 获得技能 |
| GET | `/ai1/skill/page` | `ai1:skill:query` | 获得技能分页（控制台） |
| POST | `/ai1/skill/create-my` | `ai1:skill:create` | 创建【我的】技能 |
| POST | `/ai1/skill/import-my` | `ai1:skill:create` | ZIP 导入【我的】技能 |
| POST | `/ai1/skill/generate-draft` | `ai1:skill:update` | AI 生成 SKILL.md 草稿 |
| POST | `/ai1/skill/optimize-draft` | `ai1:skill:update` | AI 优化 / 改写 SKILL.md 草稿 |
| PUT | `/ai1/skill/update-my` | `ai1:skill:update` | 更新【我的】技能 |
| PUT | `/ai1/skill/update-public-status` | `ai1:skill:publish` | 上架、下架技能市场 |

## 管理后台 - AI 技能文件（AiSkillFileController）

前缀 `/ai1/skill/file`，共 7 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/skill/file/delete` | `ai1:skill:update` | 删除技能目录或文件 |
| GET | `/ai1/skill/file/list` | — | 获得技能文件列表 |
| GET | `/ai1/skill/file/get` | — | 获得技能文件 |
| POST | `/ai1/skill/file/create` | `ai1:skill:update` | 创建技能目录或文件 |
| PUT | `/ai1/skill/file/rename` | `ai1:skill:update` | 重命名技能目录或文件 |
| PUT | `/ai1/skill/file/move` | `ai1:skill:update` | 移动技能目录或文件 |
| PUT | `/ai1/skill/file/update-content` | `ai1:skill:update` | 保存技能文件内容 |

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

## 管理后台 - AI 用量分析（AiUsageController）

前缀 `/ai1/usage`，共 4 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/usage/summary` | `ai1:usage:query` | 获得用量汇总 |
| GET | `/ai1/usage/trend` | `ai1:usage:query` | 获得用量趋势 |
| GET | `/ai1/usage/page` | `ai1:usage:query` | 获得用量明细分页 |
| GET | `/ai1/usage/summary-my` | — | 获得【我的】使用概览 |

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

## 管理后台 - AI 短剧分镜（AiDramaStoryboardController）

前缀 `/ai1/drama/storyboard`，共 18 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/drama/storyboard/delete` | — | 删除分镜 |
| GET | `/ai1/drama/storyboard/get` | — | 获得分镜 |
| GET | `/ai1/drama/storyboard/list` | — | 获得剧本版本的分镜列表 |
| GET | `/ai1/drama/storyboard/get-voice` | — | 获得镜头的声音预览 |
| GET | `/ai1/drama/storyboard/video-submission/list` | — | 获得镜头视频的提交记录 |
| POST | `/ai1/drama/storyboard/create` | — | 创建分镜 |
| POST | `/ai1/drama/storyboard/generate-video` | — | 生成镜头视频 |
| POST | `/ai1/drama/storyboard/generate-video-batch` | — | 批量生成镜头视频 |
| POST | `/ai1/drama/storyboard/generate-frame` | — | 生成镜头关键帧 |
| POST | `/ai1/drama/storyboard/generate-frame-batch` | — | 批量生成镜头关键帧 |
| POST | `/ai1/drama/storyboard/render-material` | — | 素材图片渲染为镜头视频 |
| POST | `/ai1/drama/storyboard/import-video` | — | 导入外部视频为镜头视频 |
| PUT | `/ai1/drama/storyboard/update` | — | 修改分镜 |
| PUT | `/ai1/drama/storyboard/use-previous-last-frame` | — | 承接上一镜头 |
| PUT | `/ai1/drama/storyboard/update-speakers` | — | 设置镜头的发言角色 |
| PUT | `/ai1/drama/storyboard/video-submission/resolve` | — | 确认提交结果未知的任务编号 |
| PUT | `/ai1/drama/storyboard/video-submission/confirm-fail` | — | 确认提交结果未知的提交为已失败 |
| PUT | `/ai1/drama/storyboard/video-submission/use-video` | — | 使用提交记录的视频 |

## 管理后台 - AI 短剧剧本（AiDramaScriptController）

前缀 `/ai1/drama/script`，共 14 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/drama/script/list` | — | 获得【我的】项目的剧本版本列表 |
| GET | `/ai1/drama/script/stream-resume` | — | 接续流式生成 |
| POST | `/ai1/drama/script/generate` | — | 根据故事想法生成剧本 |
| POST | `/ai1/drama/script/polish` | — | 按修改意见打磨剧本 |
| POST | `/ai1/drama/script/analyze-asset-list` | — | 从剧本分析角色、场景、道具 |
| POST | `/ai1/drama/script/generate-storyboard-list` | — | 由剧本拆分分镜 |
| POST | `/ai1/drama/script/plan-storyboard-list` | — | 由剧本规划分镜 |
| POST | `/ai1/drama/script/import-storyboard-list` | — | 导入审阅后的分镜 |
| POST | `/ai1/drama/script/generate-photography-rules` | — | 为分镜生成摄影规则 |
| POST | `/ai1/drama/script/generate-acting-notes` | — | 为分镜生成表演指导 |
| POST | `/ai1/drama/script/plan-frame-list` | — | 为分镜规划关键帧 |
| POST | `/ai1/drama/script/stream` | — | 流式生成 |
| POST | `/ai1/drama/script/create-stream` | — | 从故事想法创建项目 |
| PUT | `/ai1/drama/script/update` | — | 保存【我的】剧本 |

## 管理后台 - AI 短剧生成任务（AiDramaTaskController）

前缀 `/ai1/drama/task`，共 4 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/drama/task/page` | `ai1:drama:query` | 获得生成任务分页 |
| PUT | `/ai1/drama/task/resubmit` | `ai1:drama:task` | 重新提交 |
| PUT | `/ai1/drama/task/sync` | `ai1:drama:task` | 同步状态 |
| PUT | `/ai1/drama/task/update-fail` | `ai1:drama:task` | 标记失败 |

## 管理后台 - AI 短剧画布（AiDramaCanvasController）

前缀 `/ai1/drama/canvas`，共 4 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/drama/canvas/get` | — | 获得【我的】项目的画布 |
| GET | `/ai1/drama/canvas/get-director` | — | 获得【我的】项目的 3D 导演工程 |
| PUT | `/ai1/drama/canvas/save` | — | 保存【我的】项目的画布 |
| PUT | `/ai1/drama/canvas/save-director` | — | 保存【我的】项目的 3D 导演工程 |

## 管理后台 - AI 短剧资产（AiDramaAssetController）

前缀 `/ai1/drama/asset`，共 29 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/drama/asset/character/delete` | — | 删除角色 |
| DELETE | `/ai1/drama/asset/appearance/delete` | — | 删除角色形象 |
| DELETE | `/ai1/drama/asset/appearance/delete-candidate` | — | 删除角色形象的一张候选图 |
| DELETE | `/ai1/drama/asset/location/delete` | — | 删除场景 |
| DELETE | `/ai1/drama/asset/location/delete-candidate` | — | 删除场景的一张候选图 |
| DELETE | `/ai1/drama/asset/visual-asset/delete` | — | 删除道具 |
| DELETE | `/ai1/drama/asset/audio/delete` | — | 删除音频 |
| DELETE | `/ai1/drama/asset/motion-reference/delete` | — | 删除动作参考视频 |
| POST | `/ai1/drama/asset/character/create` | — | 创建角色 |
| POST | `/ai1/drama/asset/appearance/create` | — | 创建角色形象 |
| POST | `/ai1/drama/asset/appearance/generate-image` | — | 生成角色形象的候选图 |
| POST | `/ai1/drama/asset/location/create` | — | 创建场景 |
| POST | `/ai1/drama/asset/location/generate-image` | — | 生成场景的候选图 |
| POST | `/ai1/drama/asset/visual-asset/create` | — | 创建道具 |
| POST | `/ai1/drama/asset/visual-asset/generate-image` | — | 生成道具的图片 |
| POST | `/ai1/drama/asset/generate-missing-images` | — | 一键补齐图片 |
| POST | `/ai1/drama/asset/audio/create` | — | 上传音频 |
| POST | `/ai1/drama/asset/audio/generate` | — | 生成音频 |
| POST | `/ai1/drama/asset/audio/create-music` | — | 选用 AI 音乐为配乐 |
| POST | `/ai1/drama/asset/motion-reference/create` | — | 添加动作参考视频 |
| PUT | `/ai1/drama/asset/character/update` | — | 修改角色 |
| PUT | `/ai1/drama/asset/appearance/update` | — | 修改角色形象 |
| PUT | `/ai1/drama/asset/appearance/undo-image` | — | 撤销角色形象的上次候选图变更 |
| PUT | `/ai1/drama/asset/location/update` | — | 修改场景 |
| PUT | `/ai1/drama/asset/location/undo-image` | — | 撤销场景的上次候选图变更 |
| PUT | `/ai1/drama/asset/visual-asset/update` | — | 修改道具 |
| PUT | `/ai1/drama/asset/visual-asset/undo-image` | — | 撤销视觉资产的上次出图 |
| PUT | `/ai1/drama/asset/audio/update` | — | 修改配乐、参考音频 |
| PUT | `/ai1/drama/asset/audio/select` | — | 选用样音 |

## 管理后台 - AI 短剧项目（AiDramaProjectController）

前缀 `/ai1/drama/project`，共 12 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/drama/project/delete-my` | — | 删除【我的】项目 |
| DELETE | `/ai1/drama/project/delete` | `ai1:drama:delete` | 删除项目 |
| GET | `/ai1/drama/project/my-page` | — | 获得【我的】项目分页 |
| GET | `/ai1/drama/project/get-detail-my` | — | 获得【我的】项目详情 |
| GET | `/ai1/drama/project/market-page` | — | 获得短剧市场分页 |
| GET | `/ai1/drama/project/market-detail` | — | 获得短剧市场详情 |
| GET | `/ai1/drama/project/page` | `ai1:drama:query` | 获得项目分页 |
| GET | `/ai1/drama/project/get-detail` | `ai1:drama:query` | 获得项目详情 |
| POST | `/ai1/drama/project/create` | — | 创建项目 |
| POST | `/ai1/drama/project/compose` | — | 合成成片 |
| PUT | `/ai1/drama/project/update-my` | — | 修改【我的】项目 |
| PUT | `/ai1/drama/project/update-public` | `ai1:drama:update` | 修改项目的公开状态 |

## 管理后台 - AI 视频生成（AiVideoController）

前缀 `/ai1/video`，共 9 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/video/delete-my` | — | 删除【我的】视频 |
| DELETE | `/ai1/video/delete` | `ai1:video:delete` | 删除视频 |
| GET | `/ai1/video/my-page` | — | 获得【我的】视频分页 |
| GET | `/ai1/video/market-page` | — | 获得视频市场分页 |
| GET | `/ai1/video/get-detail` | — | 获得视频详情 |
| GET | `/ai1/video/page` | `ai1:video:query` | 获得视频分页 |
| GET | `/ai1/video/get` | `ai1:video:query` | 获得视频 |
| POST | `/ai1/video/generate` | — | 生成视频 |
| PUT | `/ai1/video/update` | `ai1:video:update` | 更新视频 |

## 管理后台 - AI 语音生成（AiSpeechController）

前缀 `/ai1/speech`，共 7 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/speech/delete-my` | — | 删除【我的】语音 |
| DELETE | `/ai1/speech/delete` | `ai1:speech:delete` | 删除语音 |
| GET | `/ai1/speech/my-page` | — | 获得【我的】语音分页 |
| GET | `/ai1/speech/get-my` | — | 获得【我的】语音 |
| GET | `/ai1/speech/page` | `ai1:speech:query` | 获得语音分页 |
| GET | `/ai1/speech/get` | `ai1:speech:query` | 获得语音 |
| POST | `/ai1/speech/generate` | — | 合成语音 |

## 管理后台 - AI 语音识别（AiAsrController）

前缀 `/ai1/asr`，共 7 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/asr/delete-my` | — | 删除【我的】识别记录 |
| DELETE | `/ai1/asr/delete` | `ai1:asr:delete` | 删除识别记录 |
| GET | `/ai1/asr/my-page` | — | 获得【我的】识别记录分页 |
| GET | `/ai1/asr/get-my` | — | 获得【我的】识别记录 |
| GET | `/ai1/asr/page` | `ai1:asr:query` | 获得识别记录分页 |
| GET | `/ai1/asr/get` | `ai1:asr:query` | 获得识别记录 |
| POST | `/ai1/asr/recognize` | — | 识别音频中的语音 |

## 管理后台 - AI 请求日志（AiRequestLogController）

前缀 `/ai1/request-log`，共 3 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| GET | `/ai1/request-log/get` | `ai1:request-log:query` | 获得请求日志 |
| GET | `/ai1/request-log/page` | `ai1:request-log:query` | 获得请求日志分页 |
| GET | `/ai1/request-log/statistics` | `ai1:request-log:query` | 获得请求日志统计 |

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

## 管理后台 - AI 音乐生成（AiMusicController）

前缀 `/ai1/music`，共 15 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/music/delete-my` | — | 删除【我的】音乐 |
| DELETE | `/ai1/music/delete` | `ai1:music:delete` | 删除音乐 |
| GET | `/ai1/music/my-page` | — | 获得【我的】音乐分页 |
| GET | `/ai1/music/market-page` | — | 获得音乐市场分页 |
| GET | `/ai1/music/get-detail` | — | 获得音乐详情 |
| GET | `/ai1/music/page` | `ai1:music:query` | 获得音乐分页 |
| GET | `/ai1/music/get` | `ai1:music:query` | 获得音乐 |
| POST | `/ai1/music/generate` | — | 生成音乐 |
| POST | `/ai1/music/extend` | — | 续写音乐 |
| POST | `/ai1/music/concat` | — | 拼接音乐 |
| POST | `/ai1/music/upload` | — | 上传音乐 |
| POST | `/ai1/music/generate-lyric` | — | 生成歌词 |
| POST | `/ai1/music/play` | — | 记录播放 |
| PUT | `/ai1/music/update-my` | — | 修改【我的】音乐 |
| PUT | `/ai1/music/update` | `ai1:music:update` | 更新音乐 |

## 管理后台 - OCR 文字识别（AiOcrController）

前缀 `/ai1/ocr`，共 8 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/ocr/delete-my` | — | 删除【我的】识别记录 |
| DELETE | `/ai1/ocr/delete` | `ai1:ocr:delete` | 删除识别记录 |
| GET | `/ai1/ocr/model-list` | — | 获得可用的文字识别模型列表 |
| GET | `/ai1/ocr/my-page` | — | 获得【我的】识别记录分页 |
| GET | `/ai1/ocr/get-my` | — | 获得【我的】识别记录 |
| GET | `/ai1/ocr/page` | `ai1:ocr:query` | 获得识别记录分页 |
| GET | `/ai1/ocr/get` | `ai1:ocr:query` | 获得识别记录 |
| POST | `/ai1/ocr/recognize` | — | 识别图片中的文字 |
