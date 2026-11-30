# AI 模块代码模式（ai1）

> 合并说明：原 `yudao-module-ai` 已并入本模块，原 ai1 的 `harness` 包已拆分到 `service/session/runtime` 与 `tool/*`；本文按当前代码结构整理。

## 1. 模块结构

```text
cn.sailstack.module.ai1
├── controller/admin/{域}/        管理端接口 + vo/
├── service/
│   ├── agent/                    Agent CRUD、草稿生成
│   ├── session/                  会话与消息
│   │   └── runtime/              AiSessionStreamRuntime：任务队列、worker、SSE、结果流
│   ├── model/                    AiModelFactory、供应商 / 模型 / 工具
│   ├── knowledge/                知识库、文档、分段
│   │   ├── index/                全文索引
│   │   └── search/               检索与召回
│   ├── mcp/                      MCP 配置与客户端
│   ├── skill/                    SKILL 定义与文件树
│   ├── memory/                   长期记忆
│   ├── workflow/                 TinyFlow 工作流
│   ├── requestlog/               请求日志（含 advisor）
│   ├── usage/                    用量聚合
│   └── creation/                 图像 / 视频 / 音乐 / 写作 / PPT / OCR / ASR / 语音 / 思维导图 / 短剧
├── tool/
│   ├── AiToolProvider            工具提供者统一接口
│   ├── AiToolContext             本次回复的工具上下文
│   ├── knowledge/                知识库检索工具
│   ├── mcp/                      MCP 工具桥接
│   ├── skill/                    SKILL 物化与执行
│   ├── websearch/                联网搜索
│   ├── function/                 内置 Function（天气、用户画像、目录列举）
│   └── method/                   方法级工具示例
├── dal/dataobject/{域}/          37 个 DO
├── dal/mysql/{域}/               Mapper
├── dal/redis/RedisKeyConstants   Stream / Lock / Topic KEY
├── framework/ai/                 模型工厂、自动配置、属性
├── enums/                        平台、状态、创作类型等枚举
├── job/                          归档、同步任务
└── util/                         AiChatUtils / AiImageUtils / AiFfmpegUtils 等
```

## 2. 模型接入

- 配置实体：`AiModelProviderDO`（`ai1_model_provider`）保存供应商的 `platform`、`baseUrl`、`apiKey`、`headers`；`AiModelDO`（`ai1_model`）保存模型标识、类型（对话 / 嵌入 / 图像 / 重排 / OCR / TTS / ASR）与参数。
- 统一工厂：`framework/ai/core/model/AiModelFactoryImpl` 按需创建并缓存：
  - `getOrCreateChatModel` / `getDefaultChatModel`
  - `getOrCreateEmbeddingModel` / `getOrCreateRerankModel`
  - `getOrCreateImageModel` / `getOrCreateMidjourneyApi` / `getOrCreateArkService` / `getOrCreateSunoApi`
  - `getOrCreateTextToSpeechModel` / `getOrCreateTranscriptionModel` / `getOrCreateOcrModel`
  - `getOrCreateVectorStore`
- 缓存键由「模型类型 + platform + apiKey + url + model + headers 指纹」组成（`buildClientCacheKey`），配置变化自然命中新 key；不手工失效旧实例。
- 供应商配置支持 `${ENV}` 占位符，只在发起调用前由 `AiCommonUtils.resolveSpringPlaceholders` 解析；接口响应仍返回占位符原文，避免密钥外泄。
- 新增平台：`AiPlatformEnum` 增加枚举 → `AiAutoConfiguration` 增加可选 Bean / 构建方法 → `AiModelFactoryImpl` 增加 switch 分支。

## 3. 工具装配（AiToolProvider）

```java
public interface AiToolProvider {
    List<ToolCallback> getToolCallbacks(AiToolContext context);
    default String getSystemPrompt(AiToolContext context, List<ToolCallback> toolCallbacks) { return null; }
}
```

- 运行时只依赖 `AiToolProvider` 装配工具，不直接调用具体实现；现有实现：知识库、MCP、SKILL、联网搜索、内置 Function。
- 每个提供方必须按**会话用户**复核资源可用性（下架、停用、无权时跳过并返回空列表），不能只依赖保存时的校验。
- `getSystemPrompt` 用于追加系统指令片段（例如可用技能清单）；为空时不追加。
- 工具体系统一用 Spring AI `ToolCallback`，LLM 以 function calling 调用；执行记录由 `AiToolCallbackRecorder` 采集，进入请求日志。

## 4. 会话流（AiSessionStreamRuntime）

- `AiSessionStreamRuntime implements SmartLifecycle`，应用启动时创建消费组，停止时取消 worker。
- 发送消息：`submit(messageId, agentId, sessionId, content, webSearch, ...)` 把任务写入 Redis Stream `ai1:session:tasks`；消费组 `ai1-session-workers` 多节点竞争消费。
- SSE 连接：`open(messageId, lastEventId)` 从结果流 `ai1:session:result:{messageId}` 回放；断线续传按 `lastEventId` 从断点继续，不重新生成。
- 停止：`cancel(sessionId)` 写入停止意图 `ai1:session:stop:{messageId}` 并发布 `ai1:session:stop` Topic，执行节点在生成循环中检查。
- 生成过程：`generate(...)` 组装系统指令、历史消息、知识库 / MCP / SKILL 工具与记忆，调用 `ChatModel` 流式生成；`AiSessionMessagePartBuffer` 聚合推理片段、正文、工具调用与引用，统一转 SSE 事件（data 为 JSON 字符串）。
- 落库：`saveAssistantMessage` 写助手消息与 token 用量；`createRequestLogAsync` 异步写 `ai1_request_log`；终态续期结果流 TTL。
- 租户：任务字段携带 `tenantId`，worker 用 `TenantUtils.execute` 还原；禁止 `executeIgnore`。

## 5. 知识库 RAG

- 三层结构：`ai1_knowledge` → `ai1_knowledge_document` → `ai1_knowledge_chunk`；文档图片单独存 `ai1_knowledge_document_image`。
- 写入链路：创建文档 → 解析（Tika / PDF / Markdown / 图片 OCR）→ 分段（字符 / Token / 语义 / 分隔符 / 正则 / 智能）→ 嵌入 → 写 Milvus；`service/knowledge/index` 负责全文索引，`service/knowledge/search` 负责向量与混合检索。
- 召回链路：`tool/knowledge/AiKnowledgeSearchToolProvider` 把知识库检索包装为 `ToolCallback`；对话时按 Agent 的 `knowledgeBaseIds` 装配。
- 向量隔离：向量库实例按嵌入模型创建并缓存，检索时用 `FilterExpressionBuilder.eq(VECTOR_STORE_METADATA_KNOWLEDGE_ID, knowledgeId)` 过滤；调用前必须先按当前租户查出知识库 DO，禁止直接使用外部传入的知识库编号。
- 召回测试、分段预览、智能分段预估由 `AiKnowledgeChunkController` 提供，均复用同一套 search / split 服务。

## 6. AI 创作

- 目录：`service/creation/{image,video,music,write,ppt,ocr,asr,speech,mindmap,drama}`，每个域一套 Controller + Service + DO + Mapper。
- 双视角：`*-my` 端点按当前登录用户隔离；管理端端点用 `@PreAuthorize("ai1:<域>:<操作>")`；列表 / 详情按 `public_status` 决定市场可见性。
- 同步 / 流式 / 异步三种形态：
  - 流式：写作、思维导图用 SSE（`Flux<CommonResult<T>>` 或 `SseEmitter`）；
  - 异步：视频、音乐、Midjourney、Suno 提交上游任务后落库，靠回调 / 定时 Job / 手动同步推进状态；
  - 同步：OCR、ASR、语音合成、PPT 生成按请求返回或落库后查询。
- 统一模型入口：创作服务只依赖 `AiModelFactoryImpl` 暴露的 Image / TTS / Transcription / OCR / Midjourney / Ark / Suno 接口，不直接 new 厂商 SDK。
- 文件产物统一走 `yudao-module-infra` 文件服务，数据库只存 URL。

## 7. 短剧

- 项目聚合：`ai1_drama_project` 是根，剧本 `ai1_drama_script` 按版本追加；分镜 `ai1_drama_storyboard` 归属剧本版本；镜头视频提交 `ai1_drama_video_submission` 每次一条，保留提交参数、上游任务、结果与提交前视频。
- 资产：角色 / 形象版本 / 场景 / 道具 / 动作参考 / 音频分别建表，均带 `project_id`；图片候选与撤销通过 `appearance` / `visual_asset` 的候选字段维护。
- 流程：故事想法 → 剧本生成 / 打磨 → 分镜规划 → 关键帧 → 镜头视频 → 合成；画布与 3D 导演台分别存 `ai1_drama_canvas` / `ai1_drama_director`。
- 长任务：`AiDramaTaskController` 提供分页、重提、同步、标记失败；生成任务与镜头视频提交都要做幂等与「结果未知」兜底。

## 8. 请求日志与用量

- `service/requestlog` 通过 advisor 采集每次模型调用的请求编号、耗时、状态、token 用量与响应元数据，落 `ai1_request_log`。
- `service/usage` 基于 `ai1_request_log` 聚合：汇总、趋势、明细、我的概览；`AiUsageMapper` 的统计列用 `COUNT(DISTINCT ...)`，日期表达式经 `SqlDialectUtils` 方言化。
- 业务表（图片 / 音乐 / 写作 / 思维导图等）冗余 `request_id` 与 input/output/total tokens，便于按业务追溯。

## 9. 权限、租户与缓存

- 权限统一 `ai1:<域>:<操作>`；管理端接口必须加 `@PreAuthorize`，个人端 `*-my` 只校验登录并按 `userId` 过滤。
- 9 张 Agent / 知识库 / 会话 / SKILL 表继承 `TenantBaseDO`，28 张创作 / 短剧 / 模型 / 日志表继承 `BaseDO`；建表统一带 `tenant_id`，由租户插件拼接；跨租户只允许通过 `TenantUtils.execute` 显式切换。
- 缓存：模型客户端、MCP 客户端、向量存储、SKILL 快照均以「编号 + 配置指纹」为 key；不要缓存用户态对象。

## 10. 扩展点

| 需求 | 改动点 |
|---|---|
| 新增模型供应商 | `AiPlatformEnum` + `AiModelFactoryImpl` + `AiAutoConfiguration` |
| 新增工具 | 实现 `AiToolProvider`，在 `getToolCallbacks` 中按 `AiToolContext` 装配 |
| 新增创作能力 | `controller/admin/creation/{域}` + `service/creation/{域}` + DO / Mapper + `ai1_*` 表 |
| 新增短剧环节 | 扩展 `service/creation/drama` 与对应 `ai1_drama_*` 表，复用 `AiDramaTaskController` 的任务模型 |
