# AI 模块（ai1）

> 合并说明：原 `yudao-module-ai`（对话、图像、音乐、写作、PPT、语音、漫剧等）已并入本模块，包名统一为 `cn.sailstack.module.ai1`，表前缀统一为 `ai1_`，接口前缀统一为 `/ai1/*`。原 `ai` 模块不再单独存在。

## 模块概述

- **模块路径**：`yudao-module-ai1-springai`（单模块布局）
- **包名**：`cn.sailstack.module.ai1`
- **定位**：基于 Spring AI 的 AI 平台，覆盖两条主线：
  1. **Agent**：Agent 编排、流式会话、知识库 RAG、MCP、SKILL、长期记忆、用量分析；
  2. **AI 创作**：图像、视频、音乐、写作、PPT、OCR、ASR、语音合成、思维导图、短剧、工作流。
- **已在 `yudao-server/pom.xml` 中引入**，随 server 启动。
- **数据规模**：37 张业务表；9 张 Agent / 知识库 / 会话 / SKILL 表继承 `TenantBaseDO`，其余 28 张创作 / 短剧 / 模型表继承 `BaseDO`，建表统一带 `tenant_id`。

### 技术栈

| 项 | 说明 |
|---|---|
| Spring AI | `cn.iocoder.spring-ai` 系列 starter，OpenAI 兼容协议接入 OpenAI / DeepSeek / Anthropic / Ollama / 通义 / 豆包 / 腾讯 / 硅基流动等 |
| 模型接入 | 统一由 `AiModelFactoryImpl` 按供应商 + 模型配置构建 `ChatModel` / `EmbeddingModel` / `ImageModel` |
| 存储 | MySQL + MyBatis-Plus、Redis / Redisson（Stream、Lock、Topic）、Milvus / Qdrant / Redis 向量库 |
| 工作流 | TinyFlow（`dev.tinyflow:tinyflow-java-core`） |
| 文档处理 | Tika、PDFBox、POI（PPT 导出） |
| 工具协议 | MCP Java SDK（WebMVC Server / Client） |
| 三方 SDK | 阿里 DashScope、火山方舟、腾讯云 OCR / TTS |

## 设计原则

| 原则 | 说明 |
|---|---|
| 供应商配置进 DB | 供应商、模型、MCP、SKILL 配置保存在 MySQL，支持 `${ENV}` 占位符，密钥留在环境变量；接口响应返回占位符原文 |
| 统一模型工厂 | `AiModelFactoryImpl` 按 `providerId + modelId + 配置指纹` 构建并缓存模型，业务层不感知厂商 SDK |
| 工具提供者统一注册 | `tool/AiToolProvider` 是统一扩展点，知识库、MCP、SKILL、联网搜索、内置 Function 各自实现，按 Agent 绑定装配 |
| 会话生成与连接解耦 | 会话消息落库 + Redis Stream 任务队列 + 结果流回放，SSE 断线可续传，worker 可独立扩容（`AiSessionStreamRuntime`） |
| 多租户 | 37 张表全部带 `tenant_id`；Redis KEY 不带租户，任务字段携带并在消费端还原租户上下文 |
| 公开市场 | Agent / 知识库 / MCP / SKILL / 图像 / 音乐 / 视频 / 短剧通过 `public_status` 控制是否上架市场 |
| 个人与管理双视角 | 创作类接口同时提供 `*-my`（当前登录用户）与管理端端点（`@PreAuthorize` 权限） |

## 核心功能

| 功能域 | 说明 | 关键实体 | 控制器 |
|---|---|---|---|
| Agent 编排 | 模型 + 系统指令 + 知识库 / MCP / SKILL 多选 + 长期记忆开关；支持草稿生成、上架市场 | `AiAgentDO` | AiAgentController |
| 会话与消息 | 会话创建 / 重命名 / 切换模型；流式发送、停止、断线续传 | `AiSessionDO`、`AiSessionMessageDO` | AiSessionController、AiSessionMessageController |
| 模型供应商 / 模型 / 工具 | 供应商维护 OpenAI 兼容端点、密钥、Header；模型分对话 / 嵌入；工具为 Function Calling 配置 | `AiModelProviderDO`、`AiModelDO`、`AiToolDO` | AiModelProviderController、AiModelController、AiToolController |
| 知识库 RAG | 知识库 → 文档 → 分段 → 向量化 → 召回测试；支持全文索引重建、图片解析 | `AiKnowledgeDO`、`AiKnowledgeDocumentDO`、`AiKnowledgeChunkDO` | AiKnowledgeController 等 4 个 |
| MCP | 远程 Streamable HTTP / 本地 stdio 配置与连通测试，运行时桥接为工具 | `AiMcpDO` | AiMcpController |
| SKILL | 技能定义 + 文件树（`SKILL.md` / `scripts/` / `reference/`），支持 ZIP 导入、AI 草稿 | `AiSkillDO`、`AiSkillFileDO` | AiSkillController、AiSkillFileController |
| 长期记忆 | 按 Agent + 用户维护 Markdown 记忆与归档水位线 | `AiAgentMemoryDO` | AiAgentMemoryController |
| 图像 | 文生图 / 图生图 / Midjourney 全量动作、提示词优化、图片市场 | `AiImageDO` | AiImageController |
| 视频 | 文生视频 / 图生视频、任务查询、市场 | `AiVideoDO` | AiVideoController |
| 音乐 | 生成、续写、拼接、歌词、上传、播放计数 | `AiMusicDO` | AiMusicController |
| 写作 | 流式写作 / 翻译 | `AiWriteDO` | AiWriteController |
| PPT | 生成、续生成、单页重绘、换图、导出 | `AiPptDO` | AiPptController |
| OCR | 图片文字识别、可用模型列表 | `AiOcrDO` | AiOcrController |
| ASR | 音频转文字 | `AiAsrDO` | AiAsrController |
| 语音合成 | 文本转语音、样音选择 | `AiSpeechDO` | AiSpeechController |
| 思维导图 | 流式生成与查询 | `AiMindMapDO` | AiMindMapController |
| 工作流 | TinyFlow 工作流配置、测试 | `AiWorkflowDO` | AiWorkflowController |
| 短剧 | 项目、剧本、分镜、角色 / 场景 / 道具、音频、画布、3D 导演台、合成 | 12 张 `ai1_drama_*` 表 | 6 个 Controller |
| 请求日志 | 模型请求明细、统计 | `AiRequestLogDO` | AiRequestLogController |
| 用量分析 | 汇总、趋势、明细、我的概览 | 无独立表，聚合请求日志 | AiUsageController |

## 接口索引

完整端点（296 个、32 个控制器）见 [api-reference.md](api-reference.md)。

| 域 | 前缀 | 端点数 | 业务说明 |
|---|---|---|---|
| Agent | `/ai1/agent` | 12 | [api-agent.md](api-agent.md) |
| 会话 | `/ai1/session`、`/ai1/session/message` | 13 | [api-session.md](api-session.md) |
| 模型 / 供应商 / 工具 | `/ai1/model`、`/ai1/model-provider`、`/ai1/tool` | 22 | [api-model.md](api-model.md) |
| 知识库 | `/ai1/knowledge` 及子路径 | 33 | [api-knowledge.md](api-knowledge.md) |
| MCP | `/ai1/mcp` | 11 | [api-mcp.md](api-mcp.md) |
| SKILL | `/ai1/skill`、`/ai1/skill/file` | 19 | [api-skill.md](api-skill.md) |
| 长期记忆 | `/ai1/agent/memory` | 8 | [api-memory.md](api-memory.md) |
| 图像 / 视频 / 音乐 / 写作 / PPT | `/ai1/image`、`/ai1/video`、`/ai1/music`、`/ai1/write`、`/ai1/ppt` | 58 | [api-reference.md](api-reference.md) |
| OCR / ASR / 语音 / 思维导图 | `/ai1/ocr`、`/ai1/asr`、`/ai1/speech`、`/ai1/mind-map` | 26 | [api-reference.md](api-reference.md) |
| 工作流 | `/ai1/workflow` | 6 | [api-reference.md](api-reference.md) |
| 短剧 | `/ai1/drama/*` | 81 | [api-reference.md](api-reference.md) |
| 请求日志 / 用量 | `/ai1/request-log`、`/ai1/usage` | 7 | [api-reference.md](api-reference.md) |

## 数据模型

37 张表，全部 `ai1_*` 前缀，完整字段见 [data-model.md](data-model.md)。

| 分组 | 表 |
|---|---|
| Agent 与记忆 | `ai1_agent`、`ai1_agent_memory` |
| 模型与工具 | `ai1_model_provider`、`ai1_model`、`ai1_tool` |
| 知识库 | `ai1_knowledge`、`ai1_knowledge_document`、`ai1_knowledge_document_image`、`ai1_knowledge_chunk` |
| 会话 | `ai1_session`、`ai1_session_message` |
| MCP / SKILL | `ai1_mcp`、`ai1_skill`、`ai1_skill_file` |
| 工作流 / 日志 | `ai1_workflow`、`ai1_request_log` |
| AI 创作 | `ai1_image`、`ai1_video`、`ai1_music`、`ai1_write`、`ai1_ppt`、`ai1_ocr`、`ai1_asr`、`ai1_speech`、`ai1_mind_map` |
| 短剧 | `ai1_drama_project`、`ai1_drama_script`、`ai1_drama_storyboard`、`ai1_drama_video_submission`、`ai1_drama_character`、`ai1_drama_character_appearance`、`ai1_drama_location`、`ai1_drama_visual_asset`、`ai1_drama_motion_reference`、`ai1_drama_audio`、`ai1_drama_canvas`、`ai1_drama_director` |

## 依赖关系

- **上游业务模块**：`yudao-module-system`（用户、部门、租户）、`yudao-module-infra`（文件、配置）。
- **框架 starter**：biz-tenant、security、mybatis、redis、job、excel、test、protection。
- **外部服务**：OpenAI 兼容模型服务、Milvus / Qdrant / Redis 向量库、MCP Server、对象存储（文件 URL）。

## 文档索引

| 文件 | 内容 |
|---|---|
| [api-reference.md](api-reference.md) | 全部 296 个端点（方法 / 路径 / 权限 / 说明） |
| [api-agent.md](api-agent.md) | Agent 编排业务说明 |
| [api-session.md](api-session.md) | 会话与流式消息 |
| [api-model.md](api-model.md) | 供应商、模型、工具 |
| [api-knowledge.md](api-knowledge.md) | 知识库、文档、分段、召回 |
| [api-mcp.md](api-mcp.md) | MCP 配置与连通测试 |
| [api-skill.md](api-skill.md) | SKILL 定义与文件树 |
| [api-memory.md](api-memory.md) | 长期记忆 |
| [data-model.md](data-model.md) | 37 张表结构、ER、Redis / Milvus |
| [code-patterns.md](code-patterns.md) | 模块代码模式 |
| [pitfalls.md](pitfalls.md) | 踩坑与注意事项 |
