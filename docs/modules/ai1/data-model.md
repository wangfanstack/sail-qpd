# AI 模块数据模型（ai1）

> 合并说明：原 `yudao-module-ai` 已并入 `yudao-module-ai1-springai`，包名统一为 `cn.sailstack.module.ai1`，表前缀统一为 `ai1_`，共 **37 张表**。
> 本文按当前 DO 生成，字段说明取自 DO JavaDoc；接口与业务语义以代码为准。

## 1. 继承与公共字段

- **9 张继承 `TenantBaseDO`**：`ai1_agent`、`ai1_knowledge`、`ai1_knowledge_chunk`、`ai1_mcp`、`ai1_agent_memory`、`ai1_session`、`ai1_session_message`、`ai1_skill`、`ai1_skill_file`。
- **28 张继承 `BaseDO`**：模型 / 供应商 / 工具、请求日志、工作流、知识库文档（及图片）、全部 AI 创作表与短剧表。
- 建表脚本统一为 37 张表加 `tenant_id`，由 `TenantDatabaseInterceptor` 按表拼接租户条件；继承 `BaseDO` 的实体不声明 `tenant_id` 字段。
- 公共列：`id`（BIGINT 自增）、`tenant_id`、`creator`、`create_time`、`updater`、`update_time`、`deleted`（逻辑删除）。
- 列表 / JSON 列由 MyBatis-Plus TypeHandler 处理：`LongListTypeHandler`、`StringListTypeHandler`、`IntegerListTypeHandler`、`JacksonTypeHandler`；标注 `autoResultMap = true` 的 DO 才生效。
- 主键序列注解 `@KeySequence("ai1_xxx_seq")` 仅用于 Oracle / PostgreSQL / Kingbase / DB2 / H2。

## 2. 表结构

### 2.1 Agent 与长期记忆

#### ai1_agent · AiAgentDO

> AI Agent

| 字段 | 类型 | 说明 |
|------|------|------|
| `code` | String | 内置 Agent 标识，例如说 default；同租户唯一; 只由初始化 SQL 写入，普通 Agent 为空，创建、更新不修改 |
| `name` | String | 名称 |
| `description` | String | 描述 |
| `avatar` | String | 头像 |
| `category` | Integer | 分类; 字典 DictTypeConstants.AI_AGENT_CATEGORY，0 为通用 |
| `sort` | Integer | 排序 |
| `user_id` | Long | 所属用户编号; 关联 AdminUserDO 的 id 编号；创建时取登录用户，管理员上架不改变归属 |
| `public_status` | Boolean | 是否公开到市场; 只有公开且启用的 Agent 出现在市场；私有 Agent 仅所属用户可见 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `system_prompt` | String | 系统指令 |
| `provider_id` | Long | 默认供应商编号; 关联 AiModelProviderDO.getId() |
| `model_id` | Long | 默认模型编号; 关联 AiModelDO.getId()，必须属于 providerId |
| `temperature` | Double | 温度参数，为空时使用模型配置 |
| `max_tokens` | Integer | 单条回复的最大 Token 数，为空时使用模型配置 |
| `welcome_message` | String | 欢迎语，新会话空态展示；为空表示不显示 |
| `preset_questions` | List<String>（JacksonTypeHandler） | 预设问题，新会话空态的快捷问题，最多 PRESET_QUESTION_MAX_COUNT 条 |
| `skill_enabled` | Boolean | 是否启用 Skills：关闭时保留绑定，运行时不挂载 read_skill |
| `skill_ids` | List<Long>（LongListTypeHandler） | Skills 编号集合; 关联 AiSkillDO.getId() |
| `mcp_enabled` | Boolean | 是否启用 MCP：关闭时保留绑定，运行时不挂载 |
| `mcp_ids` | List<Long>（LongListTypeHandler） | MCP 编号集合; 关联 AiMcpDO.getId() |
| `knowledge_enabled` | Boolean | 是否启用知识库：控制是否注册 knowledge_search 工具 |
| `knowledge_base_ids` | List<Long>（LongListTypeHandler） | 知识库编号集合; 关联 AiKnowledgeDO.getId() |
| `web_search_enabled` | Boolean | 是否启用联网搜索：开启后对话输入框显示联网按钮，按钮决定本轮是否提供 web_search、web_fetch |
| `memory_enabled` | Boolean | 是否开启长期记忆：开启后对话时注入记忆，并由 Job 归档已完成的消息 |

#### ai1_agent_memory · AiAgentMemoryDO

> AI 长期记忆

| 字段 | 类型 | 说明 |
|------|------|------|
| `agent_id` | Long | Agent 编号; 关联 AiAgentDO.getId() |
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 id 编号 |
| `content` | String | 记忆正文，Markdown 格式，按维度分节 |
| `last_message_id` | Long | 已归档的最后一条消息编号，即增量归档的水位线; 关联 AiSessionMessageDO.getId() |

### 2.2 模型与工具

#### ai1_model_provider · AiModelProviderDO

> AI 模型供应商

| 字段 | 类型 | 说明 |
|------|------|------|
| `name` | String | 名称 |
| `avatar` | String | 头像 |
| `api_key` | String | 密钥 |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `url` | String | API 地址 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `headers` | Map<String, String>（JacksonTypeHandler） | 请求头，例如说 {"X-Tenant":"demo"} |
| `remark` | String | 备注 |

#### ai1_model · AiModelDO

> AI 模型

| 字段 | 类型 | 说明 |
|------|------|------|
| `provider_id` | Long | 模型供应商编号; 关联 AiModelProviderDO.getId() |
| `name` | String | 模型名称 |
| `description` | String | 模型简介 |
| `icon_url` | String | 模型图标地址 |
| `model` | String | 模型标志 |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `type` | Integer | 类型; 枚举 AiModelTypeEnum |
| `sort` | Integer | 排序值 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `temperature` | Double | 温度参数; 用于调整生成回复的随机性和多样性程度：较低的温度值会使输出更收敛于高频词汇，较高的则增加多样性 |
| `max_tokens` | Integer | 单条回复的最大 Token 数量 |
| `input_modalities` | List<String>（StringListTypeHandler） | 输入模态数组; 枚举 AiModelInputModalityEnum，仅 AiModelTypeEnum.CHAT 使用；为空时视为仅支持 text |
| `reasoning_config` | ReasoningConfig（JacksonTypeHandler） | 思考配置; 仅 AiModelTypeEnum.CHAT 使用；为 null 时不管理思考，保持平台原有行为 |

#### ai1_tool · AiToolDO

> AI 工具

| 字段 | 类型 | 说明 |
|------|------|------|
| `name` | String | 工具名称; 对应 Bean 的名字，例如说： 1. DirectoryListToolFunction 的 Bean 名字是 directory_list; 2. WeatherQueryToolFunction 的 Bean 名字是 weather_query |
| `description` | String | 工具描述 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |

### 2.3 知识库

#### ai1_knowledge · AiKnowledgeDO

> AI 知识库

| 字段 | 类型 | 说明 |
|------|------|------|
| `name` | String | 知识库名称 |
| `description` | String | 知识库描述 |
| `avatar` | String | 头像 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `dedup_config` | DedupConfig（JacksonTypeHandler） | 上传去重配置；为空按默认值处理 |
| `user_id` | Long | 创建用户编号; 关联 AdminUserDO 的 id 字段；创建时取登录用户 |
| `public_status` | Boolean | 是否公开到广场; 公开后同租户用户可在 Agent 中绑定；仅管理员可上架、下架 |
| `retrieval_mode` | String | 检索模式; 枚举 AiKnowledgeRetrievalModeEnum |
| `embedding_model_id` | Long | 向量模型编号; 关联 AiModelDO.getId() |
| `rerank_model_id` | Long | 重排模型编号，为空表示不重排; 关联 AiModelDO.getId() |
| `rerank_model` | String | 重排模型标识; 冗余 AiModelDO.getModel() |
| `search_config` | SearchConfig（JacksonTypeHandler） | 检索配置 |
| `search_index_status` | Integer | 全文索引状态; 枚举 AiKnowledgeSearchIndexStatusEnum，由系统任务维护 |
| `parse_config` | ParseConfig（JacksonTypeHandler） | 解析配置；为空表示内置解析加默认选项 |
| `ocr_model_id` | Long | 图片文字识别（OCR）模型编号，是否调用看 ParseConfig.getImageOcrEnabled(); 关联 AiModelDO.getId() |

#### ai1_knowledge_document · AiKnowledgeDocumentDO

> AI 知识库-文档

| 字段 | 类型 | 说明 |
|------|------|------|
| `knowledge_id` | Long | 知识库编号; 关联 AiKnowledgeDO.getId() |
| `name` | String | 文档名称 |
| `url` | String | 文件 URL |
| `content` | String | 内容（解析后的纯文本，用于分段） |
| `content_length` | Integer | 文档长度 |
| `tokens` | Integer | 文档 token 数量 |
| `retrieval_count` | Integer | 召回次数 |
| `replace_document_id` | Long | 覆盖导入：待替换的旧文档编号; 关联 AiKnowledgeDocumentDO.getId()；新文档处理成功、且旧文档删除成功后清空，删除失败保留以便再次处理时重试 |
| `process_status` | Integer | 处理状态; 枚举 AiKnowledgeProcessStatusEnum；只有处理完成的文档参与召回 |
| `process_error_message` | String | 最近一次失败的可展示消息，重试开始或成功时清空 |
| `process_duration` | Long | 最近一次主流程耗时，单位毫秒 |
| `process_metadata` | ProcessMetadata（JacksonTypeHandler） | 文档处理信息：本次实际使用的解析配置、解析引擎返回的信息、自动分段实际选用的切分器 |
| `chunk_count` | Integer | 当前文档未删除的分段总数（含停用分段） |
| `chunk_strategy` | Integer | 分段方式; 枚举 AiKnowledgeChunkStrategyEnum |
| `chunk_max_tokens` | Integer | 分段最大 Token 数 |
| `chunk_overlap_tokens` | Integer | 分段重叠 Token 数；为空按切分器默认值，处理后回写实际生效值 |
| `delimiter` | String | 分隔符：单个字面量，AiKnowledgeChunkStrategyEnum.DELIMITER 时必填 |
| `chunk_regex` | String | 正则：AiKnowledgeChunkStrategyEnum.REGEX 时必填 |
| `chunk_model_id` | Long | 智能分段使用的对话模型编号：AiKnowledgeChunkStrategyEnum.SMART 时必填 |
| `file_type` | String | 文件格式，例如 pdf、docx |
| `file_size` | Long | 原文件字节数 |
| `source` | Integer | 导入方式; 枚举 AiKnowledgeDocumentSourceEnum |
| `content_hash` | String | 解析文本的 SHA-256 |
| `page_count` | Integer | 总页数 |
| `element_count` | Integer | 结构元素数量 |
| `table_count` | Integer | 表格数量 |
| `image_count` | Integer | 入库图片数 |
| `md_content` | String | 结构化解析产出的 Markdown |

#### ai1_knowledge_document_image · AiKnowledgeDocumentImageDO

> AI 知识库-文档图片 DO：一图一行，文件本体走文件服务，这里只记稳定 URL

| 字段 | 类型 | 说明 |
|------|------|------|
| `knowledge_id` | Long | 知识库编号; 关联 AiKnowledgeDO.getId()，服务端从所属文档写入 |
| `document_id` | Long | 文档编号; 关联 AiKnowledgeDocumentDO.getId() |
| `sort` | Integer | 文档内展示顺序，从 1 开始 |
| `page_no` | Integer | 来源页码，从 1 开始；PPTX 为幻灯片序号，无可靠分页的 DOCX 为空 |
| `caption` | String | 完整图注，例如「图 5 合格证列表」 |
| `figure_no` | String | 图号，例如「图 5」「Figure 2-1」 |
| `figure_title` | String | 图题，例如「合格证列表」 |
| `section_title` | String | 所属章节标题 |
| `chunk_id` | Long | 关联的图片派生检索分段编号; 关联 AiKnowledgeChunkDO.getId()；未生成派生分段为空 |
| `ocr_text` | String | OCR 识别文本 |
| `url` | String | 图片地址：文件服务返回的稳定地址；私有存储读取时按文档权限生成临时访问地址 |

#### ai1_knowledge_chunk · AiKnowledgeChunkDO

> AI 知识库-文档分段

| 字段 | 类型 | 说明 |
|------|------|------|
| `knowledge_id` | Long | 知识库编号; 关联 AiKnowledgeDO.getId() |
| `document_id` | Long | 文档编号; 关联 AiKnowledgeDocumentDO.getId() |
| `content` | String | 分段内容 |
| `content_length` | Integer | 分段内容长度 |
| `vector_id` | String | 向量库的编号 |
| `tokens` | Integer | token 数量 |
| `retrieval_count` | Integer | 召回次数 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `sort` | Integer | 文档内排序，从 1 开始；图片派生分段追加在正文之后 |
| `paragraph_index` | Integer | 原文段落序号，从 0 开始；解析器不能可靠提供位置时为空 |
| `content_hash` | String | 参与索引文本的 SHA-256 |
| `source` | Integer | 来源; 枚举 AiKnowledgeChunkSourceEnum |

### 2.4 会话

#### ai1_session · AiSessionDO

> AI 会话

| 字段 | 类型 | 说明 |
|------|------|------|
| `agent_id` | Long | Agent 编号; 关联 AiAgentDO.getId() |
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 id 编号 |
| `title` | String | 标题 |
| `model_id` | Long | 会话模型编号; 关联 AiModelDO.getId()；为空时使用 Agent 的默认模型。 有值时按该模型关联的供应商路由，可跨供应商，只影响当前会话 |
| `pinned` | Boolean | 是否置顶 |
| `pinned_time` | LocalDateTime | 置顶时间 |

#### ai1_session_message · AiSessionMessageDO

> AI 会话消息

| 字段 | 类型 | 说明 |
|------|------|------|
| `session_id` | Long | 会话编号; 关联 AiSessionDO.getId() |
| `role` | String | 角色; 枚举 AiSessionMessageRoleEnum |
| `status` | Integer | 生成状态; 枚举 AiSessionMessageStatusEnum |
| `parts` | List<Part>（JacksonTypeHandler） | 内容分块：按到达顺序保存正文、思考与工具调用 |
| `attachment_urls` | List<String>（StringListTypeHandler） | 附件地址数组，仅用户消息 |
| `chunk_ids` | List<Long>（LongListTypeHandler） | 引用的知识库分块编号数组，由 knowledge_search 登记; 关联 AiKnowledgeChunkDO.getId() |
| `web_search_pages` | List<AiWebSearchResponse.WebPage>（JacksonTypeHandler） | 联网搜索的来源网页，由 web_search、web_fetch 登记 |
| `model_id` | Long | 实际使用的模型编号; 关联 AiModelDO.getId() |
| `model` | String | 实际使用的模型标识，冗余 AiModelDO.getModel() |
| `request_id` | String | 请求编号，与 ai1_request_log 的 request_id 一一对应 |
| `input_tokens` | Long | 输入 Token 数，未知时为空 |
| `output_tokens` | Long | 输出 Token 数，未知时为空 |
| `total_tokens` | Long | 合计 Token 数：输入、输出都已知时才记录 |

### 2.5 MCP 与 SKILL

#### ai1_mcp · AiMcpDO

> AI MCP 服务

| 字段 | 类型 | 说明 |
|------|------|------|
| `name` | String | 名称 |
| `transport` | String | 传输方式; 枚举 AiMcpTransportEnum；以该列为准，保存时同步写回 config 的 transport 字段 |
| `url` | String | 服务地址，远程必填、本地为空; 切换为本地时需要清空，更新时由 AiMcpMapper#updateForSave 主动置空 |
| `headers` | Map<String, String>（JacksonTypeHandler） | 请求头，例如说 {"Authorization":"Bearer xxx"} |
| `config` | String | 完整 MCP 配置，JSON 对象; 远程：{transport, url, headers}；本地：{transport, command, args, env, cwd} |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `description` | String | 服务描述：展示在个人、广场、控制台与 Agent 资源选择器 |
| `request_timeout_ms` | Long | 单次 MCP 请求超时，单位：毫秒 |
| `user_id` | Long | 所属用户编号; 关联 AdminUserDO 的 id 编号 |
| `public_status` | Boolean | 是否公开到广场：管理员在控制台公开、下架 |
| `allowed_tools` | List<String>（StringListTypeHandler） | 允许 Agent 使用的工具名列表；为空表示没有勾选任何工具，不向 Agent 暴露；连接配置变更时清空 |
| `tools_snapshot` | List<Tool>（JacksonTypeHandler） | 工具快照：最近一次测试连接发现的工具；连接配置变更时清空 |

#### ai1_skill · AiSkillDO

> AI 技能

| 字段 | 类型 | 说明 |
|------|------|------|
| `name` | String | 技能名称; 同一租户同一所有者下规范名（忽略大小写）唯一，创建后不可修改；保留输入的大小写， 仅支持字母、数字、中划线，最多 100 个字符，必须与 SKILL.md 头信息的 name 一致 |
| `description` | String | 技能简介; 只保存给人阅读的简介，用于列表与市场展示；修改 SKILL.md 不联动覆盖。 模型看到的说明取自 SKILL.md 头信息的 description |
| `version` | String | 版本，仅作文本标记 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |
| `user_id` | Long | 所有者编号; 关联 AdminUserDO 的 id 字段 |
| `public_status` | Boolean | 是否公开到市场; 公开后同租户所有用户可浏览并在 Agent 中绑定；仅管理员可上架、下架，公开后本人仍可编辑 |

#### ai1_skill_file · AiSkillFileDO

> AI 技能文件

| 字段 | 类型 | 说明 |
|------|------|------|
| `skill_id` | Long | 技能编号; 关联 AiSkillDO.getId() |
| `parent_id` | Long | 父目录编号; 关联 AiSkillFileDO.getId()；根级为 PARENT_ID_ROOT |
| `name` | String | 文件或目录名称 |
| `type` | Integer | 类型; 枚举 AiSkillFileTypeEnum |
| `file_type` | String | 文件类型，即小写的扩展名；目录为空 |
| `content` | String | 文件内容；目录为空 |
| `file_size` | Integer | 文件大小，单位：字节（UTF-8）；目录为 0 |
| `locked` | Boolean | 是否固定; 固定节点（SKILL.md、scripts/、reference/）不可删除、改名、移动 |
| `sort` | Integer | 排序 |

### 2.6 工作流与请求日志

#### ai1_workflow · AiWorkflowDO

> AI 工作流

| 字段 | 类型 | 说明 |
|------|------|------|
| `name` | String | 工作流名称 |
| `code` | String | 工作流标识 |
| `graph` | String | 工作流模型 JSON 数据 |
| `remark` | String | 备注 |
| `status` | Integer | 状态; 枚举 CommonStatusEnum |

#### ai1_request_log · AiRequestLogDO

> AI 请求日志

| 字段 | 类型 | 说明 |
|------|------|------|
| `request_id` | String | 请求编号; 服务端在调用模型前生成的本地 UUID，唯一；与厂商响应 id 不同 |
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段，在请求开始时显式捕获 |
| `biz_type` | Integer | 业务类型; 枚举 AiRequestLogBizTypeEnum |
| `biz_id` | Long | 业务编号; 根据 bizType 不同，关联： 1. AiRequestLogBizTypeEnum.CHAT：AiSessionMessageDO.getId() 的 assistant 消息; 2. AiRequestLogBizTypeEnum.WRITE：AiWriteDO.getId(); 3. AiRequestLogBizTypeEnum.MIND_MAP：AiMindMapDO.getId() |
| `agent_id` | Long | Agent 编号; 关联 AiAgentDO.getId()；非 Session 请求为空 |
| `session_id` | Long | 会话编号; 关联 AiSessionDO.getId()；非 Session 请求为空 |
| `platform` | String | 平台; 枚举 AiPlatformEnum，调用时快照 |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() 字段，调用时快照 |
| `model` | String | 模型标志; 冗余 AiModelDO.getModel()，调用时快照 |
| `status` | Integer | 请求状态; 枚举 AiRequestLogStatusEnum |
| `error_message` | String | 错误信息 |
| `begin_time` | LocalDateTime | 开始时间 |
| `end_time` | LocalDateTime | 结束时间 |
| `duration` | Long | 执行时长，单位：毫秒 |
| `input_tokens` | Long | 输入 Token 数; 归一后的完整输入（例如说 Anthropic 包含缓存读取、写入）；未知为 null |
| `output_tokens` | Long | 输出 Token 数; 未知为 null |
| `total_tokens` | Long | 合计 Token 数; 固定为 inputTokens + outputTokens，仅两者都已知时计算；否则为 null |
| `cache_read_input_tokens` | Long | 缓存读取 Token 数; inputTokens 中命中缓存读取的部分，是其子集，不含缓存写入； 仅当每一轮模型调用的完整输入、输出与缓存读取都明确返回时记录（厂商明确返回 0 时为 0），否则为 null，历史数据为 null |
| `response_metadata` | Map<String, Object>（JacksonTypeHandler） | 响应元数据; 框架取得的响应 JSON 快照，包括 id、model、usage（含 nativeUsage）、rateLimit、promptMetadata、扩展属性、每个 generation 的 finishReason 等 |

### 2.7 AI 创作

#### ai1_image · AiImageDO

> AI 绘画

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserRespDTO.getId() |
| `prompt` | String | 提示词 |
| `negative_prompt` | String | 不希望出现的内容（反向提示词）; Midjourney 拼接为 --no；硅基流动映射为 negative_prompt |
| `input_images` | List<InputImage>（JacksonTypeHandler） | 输入图片：参考图、融图、换脸、cref、sref、蒙版 |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `mode` | Integer | 生成方式; 枚举 AiImageModeEnum |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() |
| `model` | String | 模型标识; 冗余 AiModelDO.getModel() |
| `provider_id` | Long | 提交时使用的模型供应商编号，后续的按钮动作、同步沿用; 关联 AiModelProviderDO.getId() |
| `width` | Integer | 图片宽度 |
| `height` | Integer | 图片高度 |
| `status` | Integer | 生成状态; 枚举 AiImageStatusEnum |
| `progress` | Integer | 进度，0-100 |
| `finish_time` | LocalDateTime | 完成时间 |
| `error_message` | String | 绘画错误信息 |
| `pic_url` | String | 图片地址 |
| `public_status` | Boolean | 是否公开 |
| `options` | Options（JacksonTypeHandler） | 通用模型的绘制参数; 只用于 OpenAI、通义、硅基、Stability 等通用模型 |
| `midjourney_options` | MidjourneyOptions（JacksonTypeHandler） | Midjourney 的绘制参数; 只用于 platform = AiPlatformEnum.MIDJOURNEY |
| `seedream_options` | SeedreamOptions（JacksonTypeHandler） | Seedream 的绘制参数; 只用于 platform = AiPlatformEnum.BYTEDANCE |
| `task_id` | String | 上游服务商的任务编号; 1. midjourney proxy：关联的 task id，不唯一（提交返回 21 时会复用已有任务） |
| `parent_id` | Long | 来源记录编号：Midjourney 按钮动作、局部重绘的来源; 关联 AiImageDO.getId() |

#### ai1_video · AiVideoDO

> AI 视频

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `type` | Integer | 创作类型; 枚举 AiVideoTypeEnum |
| `mode` | String | 生成方式：只有视频生成使用; 枚举 AiVideoModeEnum |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() |
| `model` | String | 模型标识，冗余 AiModelDO.getModel()；即梦为 req_key |
| `provider_id` | Long | 模型供应商编号（提交时绑定）; 关联 AiModelProviderDO.getId()；查询按它访问服务商，不跟随模型之后的关联变化 |
| `prompt` | String | 提示词：数字人口播、动作模仿可为空 |
| `resolution` | String | 分辨率，例如 720p、1080P（大小写按模型） |
| `ratio` | String | 画面比例，例如 16:9、9:16 |
| `duration` | Integer | 时长（秒）：未指定时，完成后取服务商返回的时长 |
| `options` | Options（JacksonTypeHandler） | 其它生成参数快照：「做同款」带回表单 |
| `input_urls` | Map<String, List<String>>（JacksonTypeHandler） | 输入文件：键为角色，值为文件服务的地址; 键为 AiVideoInputRoleEnum.getRole() |
| `status` | Integer | 状态; 枚举 AiVideoStatusEnum |
| `progress` | Integer | 进度（0-100）：服务商不返回进度，目前只在完成时置为 100 |
| `task_id` | String | 服务商的任务编号 |
| `error_message` | String | 错误信息 |
| `finish_time` | LocalDateTime | 完成时间 |
| `video_url` | String | 视频地址：转存到文件服务后的地址，不保存服务商的临时地址 |
| `cover_url` | String | 封面地址 |
| `public_status` | Boolean | 是否公开 |

#### ai1_music · AiMusicDO

> AI 音乐

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `generate_mode` | Integer | 生成模式; 枚举 AiMusicGenerateModeEnum |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() |
| `model` | String | 模型标识（mv），冗余 AiModelDO.getModel() |
| `provider_id` | Long | 模型供应商编号（提交时绑定）; 关联 AiModelProviderDO.getId()；查询、续写、拼接都按它访问中转，不跟随模型之后的关联变化 |
| `title` | String | 音乐名称 |
| `prompt` | String | 歌曲描述（灵感模式） |
| `lyric` | String | 歌词 |
| `tags` | String | 音乐风格，多个使用英文逗号分隔 |
| `make_instrumental` | Boolean | 是否纯音乐 |
| `ref_music_id` | Long | 来源音乐编号（续写、拼接）; 关联 AiMusicDO.getId() |
| `extend_seconds` | Integer | 续写起点（秒） |
| `cover_url` | String | 封面地址 |
| `audio_url` | String | 音频地址 |
| `video_url` | String | 视频地址：只记录中转返回值，不转存，可能为空 |
| `duration` | Double | 时长（秒） |
| `status` | Integer | 状态; 枚举 AiMusicStatusEnum |
| `progress` | Integer | 进度（0-100） |
| `error_message` | String | 错误信息 |
| `public_status` | Boolean | 是否公开 |
| `play_count` | Integer | 播放次数 |
| `task_id` | String | 供应商任务编号 |
| `clip_id` | String | 供应商歌曲编号；占位行拆分前为空 |
| `finish_time` | LocalDateTime | 完成时间 |

#### ai1_write · AiWriteDO

> AI 写作

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `type` | Integer | 写作类型; 枚举 AiWriteTypeEnum |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() |
| `model` | String | 模型 |
| `prompt` | String | 生成内容提示 |
| `generated_content` | String | 生成的内容 |
| `original_content` | String | 原文 |
| `length` | Integer | 长度提示词; 字典：DictTypeConstants.AI_WRITE_LENGTH |
| `format` | Integer | 格式提示词; 字典：DictTypeConstants.AI_WRITE_FORMAT |
| `tone` | Integer | 语气提示词; 字典：DictTypeConstants.AI_WRITE_TONE |
| `language` | Integer | 语言提示词; 字典：DictTypeConstants.AI_WRITE_LANGUAGE |
| `scene_params` | SceneParams（JacksonTypeHandler） | 场景参数：现有列放不下的参数，只保存本场景的键；不需要参数的场景为 null |
| `error_message` | String | 错误信息 |
| `request_id` | String | 请求编号; 关联 AiRequestLogDO.getRequestId() |
| `input_tokens` | Long | 输入 Token 数; 未知为 null |
| `output_tokens` | Long | 输出 Token 数; 未知为 null |
| `total_tokens` | Long | 合计 Token 数; 输入、输出都已知时才有值，否则为 null |

#### ai1_ppt · AiPptDO

> AI PPT

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `title` | String | 标题 |
| `source` | Integer | 素材来源; 枚举 AiPptSourceEnum |
| `content` | String | 大纲或材料文本 |
| `file_url` | String | 上传材料文件地址 |
| `prompt` | String | 风格与设计要求 |
| `mode` | Integer | 格式; 枚举 AiPptModeEnum |
| `language` | String | 语言：zh-CN、en |
| `page_count` | Integer | 请求页数 |
| `chat_model_id` | Long | 对话模型编号（生成分镜）; 关联 AiModelDO.getId() |
| `image_model_id` | Long | 绘图模型编号（整页图）; 关联 AiModelDO.getId() |
| `slides` | List<Slide>（JacksonTypeHandler） | 分镜与配图 |
| `cover_url` | String | 封面图地址; 冗余 slides 第一张有图的页的当前图，用于列表展示 |
| `slide_count` | Integer | 分镜页数，0 表示还在分镜阶段; 冗余 slides 的数量，用于列表展示进度 |
| `finish_count` | Integer | 已有配图页数; 冗余 slides 中有图的数量，用于列表展示进度 |
| `status` | Integer | 状态; 枚举 AiPptStatusEnum |
| `attempt` | Integer | 生成轮次：每次进入生成中（新建、继续生成、单页重绘）加 1；切换版本也加 1; 异步执行者记住开始时的轮次，只在任务仍为生成中、且轮次未变时写入； 超时后继续生成、再次重绘时，上一轮迟到的分镜、图片、失败结果都会被丢弃，不会覆盖或结束新一轮。 用户的修改（继续生成、重绘、切换版本）都会加 1，基于旧数据的并发修改会失败，不会互相覆盖 |
| `error_message` | String | 失败原因 |
| `finish_time` | LocalDateTime | 完成时间 |

#### ai1_ocr · AiOcrDO

> AI 文字识别

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() 字段 |
| `model_name` | String | 模型名字，冗余 AiModelDO.getName() |
| `platform` | String | 平台，冗余 AiModelDO.getPlatform() |
| `model` | String | 模型标识，冗余 AiModelDO.getModel() |
| `file_name` | String | 图片文件名 |
| `image_url` | String | 图片文件地址 |
| `status` | Integer | 识别状态; 枚举 AiOcrStatusEnum |
| `original_text` | String | 识别出的原文；图片中没有文字时为空字符串 |
| `error_message` | String | 失败原因 |
| `duration` | Integer | 识别耗时，单位：毫秒 |

#### ai1_asr · AiAsrDO

> AI 语音识别

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() 字段 |
| `model_name` | String | 模型名字，冗余 AiModelDO.getName() |
| `platform` | String | 平台，冗余 AiModelDO.getPlatform() |
| `model` | String | 模型标识，冗余 AiModelDO.getModel() |
| `file_name` | String | 音频文件名 |
| `audio_url` | String | 音频文件地址 |
| `status` | Integer | 识别状态; 枚举 AiAsrStatusEnum |
| `original_text` | String | 识别出的原文；音频中没有语音时为空字符串 |
| `error_message` | String | 失败原因 |
| `duration` | Integer | 识别耗时，单位：毫秒 |

#### ai1_speech · AiSpeechDO

> AI 语音

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 id 字段 |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() |
| `platform` | String | 平台：提交时的快照; 枚举 AiPlatformEnum |
| `model` | String | 模型标识：提交时的快照 |
| `provider_id` | Long | 模型供应商编号：提交时绑定，异步任务后续按它查询; 关联 AiModelProviderDO.getId() |
| `input_text` | String | 朗读文本 |
| `voice` | String | 音色 |
| `format` | String | 音频格式; 例如说：mp3、wav、flac、ogg_opus |
| `speed` | Double | 语速倍数，最多两位小数；为空时为 1 |
| `status` | Integer | 状态; 枚举 AiSpeechStatusEnum |
| `task_id` | String | 服务商的任务编号：异步任务（腾讯云）可轮询的编号；同步合成为空 |
| `audio_url` | String | 音频地址 |
| `audio_size` | Integer | 音频大小，单位：字节 |
| `error_message` | String | 错误信息：已脱敏 |
| `finish_time` | LocalDateTime | 完成时间：已完成、已失败时记录 |

#### ai1_mind_map · AiMindMapDO

> AI 思维导图

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `platform` | String | 平台; 枚举 AiPlatformEnum |
| `model_id` | Long | 模型编号; 关联 AiModelDO.getId() |
| `model` | String | 模型 |
| `prompt` | String | 生成内容提示 |
| `generated_content` | String | 生成的内容 |
| `error_message` | String | 错误信息 |
| `request_id` | String | 请求编号; 关联 AiRequestLogDO.getRequestId() |
| `input_tokens` | Long | 输入 Token 数; 未知为 null |
| `output_tokens` | Long | 输出 Token 数; 未知为 null |
| `total_tokens` | Long | 合计 Token 数; 输入、输出都已知时才有值，否则为 null |

### 2.8 短剧

#### ai1_drama_project · AiDramaProjectDO

> AI 短剧项目

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | Long | 用户编号; 关联 AdminUserDO 的 userId 字段 |
| `name` | String | 项目名称 |
| `description` | String | 项目简介：AI 润色故事想法的结果，也作为生成剧本的输入 |
| `idea` | String | 故事想法 |
| `style` | Integer | 画风; 枚举 AiDramaStyleEnum |
| `aesthetic_skill_id` | Long | 审美技能编号：出图时使用的视觉风格技能；为空表示不使用; 关联 AiSkillDO.getId() |
| `director_skill_id` | Long | 导演技能编号：导演风格技能；为空表示不使用; 关联 AiSkillDO.getId() |
| `storyboard_skill_ids` | List<Long>（JacksonTypeHandler） | 分镜技能编号数组：规划、审阅分镜时按顺序使用; 关联 AiSkillDO.getId() |
| `status` | Integer | 项目状态; 枚举 AiDramaProjectStatusEnum |
| `public_status` | Boolean | 是否公开：只有成片成功后才能公开 |
| `compose_aspect_ratio` | String | 画幅，默认 9:16：项目的设置，用于生成镜头视频与成片; 枚举 AiDramaAspectRatioEnum |
| `compose_transition_type` | Integer | 转场类型; 枚举 AiDramaTransitionTypeEnum |
| `compose_transition_duration_seconds` | Double | 转场时长（秒） |
| `compose_status` | Integer | 最近一次成片的状态; 枚举 AiDramaStatusEnum，为空表示未合成 |
| `compose_task_id` | String | 合成任务编号：每次提交合成生成一个；异步合成的最终回写以它为条件，被标记失败后又重新合成时，旧的执行结果不再写入 |
| `compose_progress` | Integer | 合成进度，0 ~ 100 |
| `compose_file_url` | String | 成片地址（文件服务） |
| `compose_duration` | Double | 成片时长（秒） |
| `compose_storyboard_count` | Integer | 成片镜头数：成片实际拼接的镜头数，合成时可只选部分镜头 |
| `compose_error_message` | String | 合成失败原因 |
| `compose_finish_time` | LocalDateTime | 最近一次合成完成时间 |
| `compose_videos` | List<ComposeVideo>（JacksonTypeHandler） | 成片使用的镜头视频：按拼接顺序，合成成功时记录提交合成时的镜头与视频地址； 用于判断成片是否需要重新合成（镜头视频被替换、镜头被删除等），为空表示没有记录（不判断） |

#### ai1_drama_script · AiDramaScriptDO

> AI 短剧剧本

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `title` | String | 剧本标题 |
| `tone` | String | 叙事基调 |
| `outline` | String | 剧情大纲：公开作品作为剧情简介 |
| `content` | String | 剧本正文 |
| `source` | Integer | 剧本来源; 枚举 AiDramaScriptSourceEnum |
| `creation_mode` | Integer | 创作模式：生成、打磨剧本时的创作方式; 枚举 AiDramaScriptCreationModeEnum |
| `source_material` | String | 创作资料：生成、打磨剧本时参考的原始资料 |
| `worldbuilding` | String | 世界观设定：生成、打磨剧本时使用 |
| `revision_note` | String | 修订要求：本版剧本当前的制作与修订要求，修改时整体替换；之前的要求保留在旧版本剧本中 |

#### ai1_drama_storyboard · AiDramaStoryboardDO

> AI 短剧分镜（镜头）

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `script_id` | Long | 采用的剧本编号; 关联 AiDramaScriptDO.getId() |
| `scene_no` | Integer | 镜头序号 |
| `title` | String | 镜头标题 |
| `source_text` | String | 剧本原文：本镜对应的剧本片段 |
| `scene_text` | String | 画面描述：本镜画面内容的文字说明，用于展示 |
| `scene_type` | Integer | 场景类型; 枚举 AiDramaSceneTypeEnum |
| `shot_type` | String | 景别 |
| `camera_move` | String | 运镜 |
| `duration` | Integer | 预计时长（秒） |
| `photography_rules` | Map<String, Object>（JacksonTypeHandler） | 摄影规则：光线、景深、构图、色调等，JSON 对象 |
| `acting_notes` | List<ActingNote>（JacksonTypeHandler） | 表演指导：逐个出镜角色的表演指令 |
| `image_prompt` | String | 图片提示词：生成起始帧图片使用 |
| `video_prompt` | String | 视频提示词 |
| `dialogues` | List<Dialogue>（JacksonTypeHandler） | 台词正文：按顺序的发言人与台词 |
| `characters` | List<CharacterRef>（JacksonTypeHandler） | 出场角色：每个角色引用一个形象，并指定站位 |
| `location_id` | Long | 引用的场景编号; 关联 AiDramaLocationDO.getId() |
| `visual_asset_ids` | List<Long>（JacksonTypeHandler） | 本镜显式指定的道具编号：优先于道具的默认关联 ReferenceImages.getShotNumbers(); 1. 为空（null）：未指定，按道具的默认关联确定本镜道具; 2. 空数组：明确本镜没有道具; 关联 AiDramaVisualAssetDO.getId() |
| `continuity` | Continuity（JacksonTypeHandler） | 连续性设置：逐镜可选的生成设置 |
| `task_id` | String | 上游视频任务编号; 待处理（提交服务商期间）为本次的提交编号；提交、查询的回写都以它为条件，被标记失败后又重新提交时，旧的结果不再写入 |
| `video_status` | Integer | 镜头视频状态; 枚举 AiDramaStatusEnum，为空表示未生成 |
| `video_url` | String | 镜头视频地址（文件服务） |
| `last_frame_url` | String | 镜头视频尾帧地址（文件服务）：供下一镜承接 |
| `video_model_id` | Long | 镜头的视频模型编号：编辑时可预设，生成时优先使用；也记录生成使用的，查询任务时按它取密钥; 关联 AiModelDO.getId() |
| `video_model` | String | 视频模型标识：生成时的快照; 冗余 AiModelDO.getModel() |
| `video_resolution` | String | 生成使用的分辨率，例如 720p、768P（大小写按模型）：重新提交时沿用；空串表示不传 |
| `error_message` | String | 镜头视频失败原因 |

#### ai1_drama_video_submission · AiDramaVideoSubmissionDO

> AI 短剧镜头视频提交记录 DO：每次提交镜头视频一条，记录提交参数、上游任务与结果，以及提交前的视频

| 字段 | 类型 | 说明 |
|------|------|------|
| `request_id` | String | 请求编号：前端每次提交生成的 UUID，同一请求重复提交时据此识别 |
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `storyboard_id` | Long | 分镜编号; 关联 AiDramaStoryboardDO.getId() |
| `parameters_hash` | String | 参数哈希：提交参数的 SHA-256，同一请求编号的参数不一致时拒绝；只存哈希，不存完整参数 |
| `model_id` | Long | 视频模型编号; 关联 AiModelDO.getId() |
| `model` | String | 视频模型标识：提交时的快照; 冗余 AiModelDO.getModel() |
| `first_frame_url` | String | 本次提交的首帧地址：图生视频时为提交的首帧，参考生视频、文生视频时为空; 查询服务商时按它构建：可灵的查询路径依赖创建时是否有首帧，不能按提交后的关键帧、资产重新推导 |
| `task_id` | String | 上游视频任务编号：服务商受理后返回 |
| `status` | Integer | 状态; 枚举 AiDramaStatusEnum：待处理为提交服务商期间，此时没有上游任务编号；进程中断后仍为待处理且没有上游任务编号的，提交结果未知 |
| `video_url` | String | 视频地址（文件服务） |
| `last_frame_url` | String | 视频尾帧地址（文件服务） |
| `error_message` | String | 失败原因 |
| `previous_video` | VideoSnapshot（JacksonTypeHandler） | 提交前的视频：提交时分镜的视频快照 |

#### ai1_drama_character · AiDramaCharacterDO

> AI 短剧角色

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `name` | String | 角色名称 |
| `aliases` | String | 别名、称呼，多个以逗号分隔：用于识别剧本、分镜中的角色 |
| `role_level` | String | 角色层级; 枚举 AiDramaCharacterRoleLevelEnum |
| `sex` | Integer | 性别; 枚举 SexEnum |
| `age_range` | String | 年龄段，例如「约二十五岁」「成年」 |
| `personality_tags` | List<String>（JacksonTypeHandler） | 性格标签数组 |
| `costume_tier` | Integer | 服装华丽度; 枚举 AiDramaCharacterCostumeTierEnum |
| `description` | String | 角色设定 |
| `prompt` | String | 角色出图提示词 |
| `reference_image_url` | String | 角色参考图 |
| `voice_description` | String | 声音描述：自然语言描述角色的声音，例如「三十岁男声，低沉、语速偏慢」，生成角色样音时使用 |
| `sample_text` | String | 样音文本：生成角色样音时朗读的正文 |
| `sample_audio_id` | Long | 当前选用的角色样音编号：为空表示未选; 关联 AiDramaAudioDO.getId() |

#### ai1_drama_character_appearance · AiDramaCharacterAppearanceDO

> AI 短剧角色形象版本

| 字段 | 类型 | 说明 |
|------|------|------|
| `character_id` | Long | 角色编号; 关联 AiDramaCharacterDO.getId() |
| `appearance_index` | Integer | 形象序号，从 0 开始：0 表示主形象，其余为角色下的第几个变化形象 |
| `change_reason` | String | 形象变化原因，例如换装、受伤 |
| `description` | String | 形象设定 |
| `reference_image_url` | String | 形象参考图：区别于角色的参考图 AiDramaCharacterDO.getReferenceImageUrl() |
| `image_urls` | List<String>（JacksonTypeHandler） | 候选图地址数组（文件服务） |
| `image_descriptions` | List<String>（JacksonTypeHandler） | 候选图描述数组：与 imageUrls 按下标一一对应，为生成该图时的提示词 |
| `selected_index` | Integer | 选用的候选下标 |
| `previous_image_urls` | List<String>（JacksonTypeHandler） | 上一轮候选图地址数组：重新生成后保留，用于撤销 |
| `previous_descriptions` | List<String>（JacksonTypeHandler） | 上一轮候选图描述数组：与 previousImageUrls 按下标一一对应 |
| `model_id` | Long | 最近一次出图使用的绘画模型编号：供重试与展示; 关联 AiModelDO.getId() |
| `task_id` | String | 出图任务编号：每次提交出图生成一个；异步出图的最终回写以它为条件，被标记失败后又重新提交时，旧的执行结果不再写入 |
| `status` | Integer | 最近一次生成的状态; 枚举 AiDramaStatusEnum，为空表示未生成 |
| `error_message` | String | 生成失败原因 |

#### ai1_drama_location · AiDramaLocationDO

> AI 短剧场景

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `name` | String | 场景名称 |
| `description` | String | 场景设定 |
| `crowd` | Boolean | 是否有背景人群 |
| `crowd_description` | String | 背景人群描述 |
| `available_slots` | List<String>（JacksonTypeHandler） | 可站位置数组：分镜中角色的站位从中选取 |
| `descriptions` | List<String>（JacksonTypeHandler） | 出图描述数组：多条差异化的场景出图描述 |
| `reference_image_url` | String | 用户参考图 |
| `image_urls` | List<String>（JacksonTypeHandler） | 候选图地址数组（文件服务） |
| `image_descriptions` | List<String>（JacksonTypeHandler） | 候选图描述数组：与 imageUrls 按下标一一对应，为生成该图时的提示词 |
| `selected_index` | Integer | 选用的候选下标 |
| `previous_image_urls` | List<String>（JacksonTypeHandler） | 上一轮候选图地址数组：重新生成后保留，用于撤销 |
| `previous_descriptions` | List<String>（JacksonTypeHandler） | 上一轮候选图描述数组：与 previousImageUrls 按下标一一对应 |
| `model_id` | Long | 最近一次出图使用的绘画模型编号：供重试与展示; 关联 AiModelDO.getId() |
| `task_id` | String | 出图任务编号：每次提交出图生成一个；异步出图的最终回写以它为条件，被标记失败后又重新提交时，旧的执行结果不再写入 |
| `status` | Integer | 最近一次生成的状态; 枚举 AiDramaStatusEnum，为空表示未生成 |
| `error_message` | String | 生成失败原因 |

#### ai1_drama_visual_asset · AiDramaVisualAssetDO

> AI 短剧视觉资产（道具等）

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `storyboard_id` | Long | 所属分镜编号：关键帧所属的分镜；道具等未绑定分镜时为空; 关联 AiDramaStoryboardDO.getId() |
| `parent_id` | Long | 父资产编号：历史记录所属的当前资产；当前资产为空; 关联 AiDramaVisualAssetDO.getId() |
| `kind` | Integer | 资产类型; 枚举 AiDramaVisualAssetKindEnum |
| `title` | String | 资产名称 |
| `prompt` | String | 出图提示词 |
| `reference_images` | ReferenceImages（JacksonTypeHandler） | 出图参考：参考图及判断关键帧是否过期的版本 |
| `image_url` | String | 结果图地址（文件服务） |
| `model_id` | Long | 生成使用的绘画模型编号; 关联 AiModelDO.getId() |
| `model` | String | 模型标识：生成时的快照; 冗余 AiModelDO.getModel() |
| `source_hash` | String | 出图输入摘要：对本次出图的输入计算，用于判断当前生成输入是否已变更 |
| `task_id` | String | 出图任务编号：每次提交出图生成一个；异步出图的最终回写以它为条件，被标记失败后又重新提交时，旧的执行结果不再写入 |
| `status` | Integer | 最近一次生成的状态; 枚举 AiDramaStatusEnum，为空表示未生成 |
| `error_message` | String | 失败原因 |

#### ai1_drama_motion_reference · AiDramaMotionReferenceDO

> AI 短剧动作参考 DO：短剧项目内上传的动作参考视频素材

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `name` | String | 名称 |
| `file_url` | String | 视频地址（文件服务）：分镜选用时写入 Continuity.getReferenceVideoUrls() |
| `duration` | Double | 时长（秒） |

#### ai1_drama_audio · AiDramaAudioDO

> AI 短剧音频 DO：角色样音、旁白、对白、配乐、参考音频

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `character_id` | Long | 角色编号：角色样音时为样音所属的角色；旁白、对白为空（对白的发言角色按分镜的台词确定）; 关联 AiDramaCharacterDO.getId() |
| `type` | Integer | 类型; 枚举 AiDramaAudioTypeEnum |
| `name` | String | 名称 |
| `text` | String | 文案：合成本条音频的文本 |
| `voice` | String | 音色：合成本条音频使用的 TTS 音色 |
| `storyboard_id` | Long | 分镜编号：对白时为所属的分镜；其它类型为空（配乐、参考音频见 storyboardIds）; 关联 AiDramaStoryboardDO.getId() |
| `duration` | Double | 时长（秒）：保留小数，配乐、参考音频、角色样音按实际时长裁剪与混音 |
| `file_url` | String | 文件地址（文件服务） |
| `storyboard_ids` | List<Long>（JacksonTypeHandler） | 使用的分镜编号数组：配乐、参考音频使用；为空表示未选用（候选）; 关联 AiDramaStoryboardDO.getId() |
| `volume` | Double | 音量：0 ~ 1，配乐混音使用 |
| `start_offset` | Double | 起播位置（秒）：从音频的第几秒开始使用 |
| `music_id` | Long | AI 音乐编号：本项目生成的配乐使用，生成中为占位的那首，选用后为选中的那首；同批生成的其它版本由 AI 音乐记录提供；上传的音频为空; 关联 AiMusicDO.getId() |

#### ai1_drama_canvas · AiDramaCanvasDO

> AI 短剧画布 DO：短剧项目内的流程画布，每个项目一份

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `revision` | Long | 修订号：每次保存加 1，用于避免多个窗口互相覆盖 |
| `document` | Map<String, Object>（JacksonTypeHandler） | 画布文档：节点、连线等，JSON 对象 |

#### ai1_drama_director · AiDramaDirectorDO

> AI 短剧导演台 DO：短剧项目画布中预演节点对应的导演台文档，每个节点一份

| 字段 | 类型 | 说明 |
|------|------|------|
| `project_id` | Long | 项目编号; 关联 AiDramaProjectDO.getId() |
| `node_id` | String | 画布节点编号：对应画布中预演节点的 id; 关联 AiDramaCanvasDO.getDocument() 中的节点 |
| `revision` | Long | 修订号：每次保存加 1，用于避免多个窗口互相覆盖 |
| `document` | Map<String, Object>（JacksonTypeHandler） | 导演台文档：场景、机位、角色走位等，JSON 对象 |

## 3. 实体关系

```text
ai1_model_provider 1 ── N ai1_model
ai1_model          1 ── N ai1_agent（对话模型）、ai1_knowledge（嵌入 / 重排模型）
ai1_agent          1 ── N ai1_session ── 1:N ai1_session_message
ai1_agent + user   1 ── 1 ai1_agent_memory（(agent_id, user_id) 唯一）
ai1_knowledge      1 ── N ai1_knowledge_document ── 1:N ai1_knowledge_chunk
ai1_knowledge_document 1 ── N ai1_knowledge_document_image
ai1_skill          1 ── N ai1_skill_file（parent_id 目录树）
ai1_drama_project  1 ── N ai1_drama_script / ai1_drama_storyboard / ai1_drama_character
                  1 ── N ai1_drama_location / ai1_drama_visual_asset / ai1_drama_motion_reference
                  1 ── N ai1_drama_audio / ai1_drama_canvas / ai1_drama_director
ai1_drama_storyboard 1 ── N ai1_drama_video_submission
```

- Agent 与知识库、MCP、SKILL 为多对多逻辑关联：`knowledge_base_ids` / `mcp_ids` / `skill_ids` 以逗号分隔 ID 存 MySQL，Mapper 用 `FIND_IN_SET` 查询，不建中间表。
- 短剧的 12 张表以 `project_id` 聚合，剧本按版本追加，分镜按 `script_id` 归属，视频提交记录保留每次生成的参数与结果。

## 4. 全部数据表清单

| 表名 | DO | 说明 |
|------|-----|------|

| `ai1_agent` | `AiAgentDO` | AI Agent |
| `ai1_agent_memory` | `AiAgentMemoryDO` | AI 长期记忆 |
| `ai1_model_provider` | `AiModelProviderDO` | AI 模型供应商 |
| `ai1_model` | `AiModelDO` | AI 模型 |
| `ai1_tool` | `AiToolDO` | AI 工具 |
| `ai1_knowledge` | `AiKnowledgeDO` | AI 知识库 |
| `ai1_knowledge_document` | `AiKnowledgeDocumentDO` | AI 知识库-文档 |
| `ai1_knowledge_document_image` | `AiKnowledgeDocumentImageDO` | AI 知识库-文档图片 DO：一图一行，文件本体走文件服务，这里只记稳定 URL |
| `ai1_knowledge_chunk` | `AiKnowledgeChunkDO` | AI 知识库-文档分段 |
| `ai1_session` | `AiSessionDO` | AI 会话 |
| `ai1_session_message` | `AiSessionMessageDO` | AI 会话消息 |
| `ai1_mcp` | `AiMcpDO` | AI MCP 服务 |
| `ai1_skill` | `AiSkillDO` | AI 技能 |
| `ai1_skill_file` | `AiSkillFileDO` | AI 技能文件 |
| `ai1_workflow` | `AiWorkflowDO` | AI 工作流 |
| `ai1_request_log` | `AiRequestLogDO` | AI 请求日志 |
| `ai1_image` | `AiImageDO` | AI 绘画 |
| `ai1_video` | `AiVideoDO` | AI 视频 |
| `ai1_music` | `AiMusicDO` | AI 音乐 |
| `ai1_write` | `AiWriteDO` | AI 写作 |
| `ai1_ppt` | `AiPptDO` | AI PPT |
| `ai1_ocr` | `AiOcrDO` | AI 文字识别 |
| `ai1_asr` | `AiAsrDO` | AI 语音识别 |
| `ai1_speech` | `AiSpeechDO` | AI 语音 |
| `ai1_mind_map` | `AiMindMapDO` | AI 思维导图 |
| `ai1_drama_project` | `AiDramaProjectDO` | AI 短剧项目 |
| `ai1_drama_script` | `AiDramaScriptDO` | AI 短剧剧本 |
| `ai1_drama_storyboard` | `AiDramaStoryboardDO` | AI 短剧分镜（镜头） |
| `ai1_drama_video_submission` | `AiDramaVideoSubmissionDO` | AI 短剧镜头视频提交记录 DO：每次提交镜头视频一条，记录提交参数、上游任务与结果，以及提交前的视频 |
| `ai1_drama_character` | `AiDramaCharacterDO` | AI 短剧角色 |
| `ai1_drama_character_appearance` | `AiDramaCharacterAppearanceDO` | AI 短剧角色形象版本 |
| `ai1_drama_location` | `AiDramaLocationDO` | AI 短剧场景 |
| `ai1_drama_visual_asset` | `AiDramaVisualAssetDO` | AI 短剧视觉资产（道具等） |
| `ai1_drama_motion_reference` | `AiDramaMotionReferenceDO` | AI 短剧动作参考 DO：短剧项目内上传的动作参考视频素材 |
| `ai1_drama_audio` | `AiDramaAudioDO` | AI 短剧音频 DO：角色样音、旁白、对白、配乐、参考音频 |
| `ai1_drama_canvas` | `AiDramaCanvasDO` | AI 短剧画布 DO：短剧项目内的流程画布，每个项目一份 |
| `ai1_drama_director` | `AiDramaDirectorDO` | AI 短剧导演台 DO：短剧项目画布中预演节点对应的导演台文档，每个节点一份 |

## 5. 其他持久化结构

除 MySQL 外，ai1 还使用 Redis（Redisson）、Milvus 与本地文件系统。

### 5.1 Redis

KEY 常量定义于 `dal/redis/RedisKeyConstants`，使用 Redisson 原生 `RStream` / `RTopic` / `RBucket` + StringCodec，避免项目 RedisTemplate 的 JSON 序列化破坏 Stream 字段。

| KEY 格式 | 类型 | 说明 |
|----------|------|------|
| `ai1:session:tasks` | Stream | 会话生成任务队列，消费组 `ai1-session-workers`；任务字段携带 tenantId / messageId / agentId / sessionId / content |
| `ai1:session:task-lock:{messageId}` | RLock | 会话生成任务执行锁，按助手消息编号隔离 |
| `ai1:session:result:{messageId}` | Stream | 会话结果流，按助手消息编号隔离，支持断线续传 |
| `ai1:session:stop:{messageId}` | String | 停止意图，覆盖排队中与执行中的任务 |
| `ai1:session:stop` | Topic | 停止通知，即时唤醒执行节点 |
| `ai1:knowledge:document-import-lock:{tenantId}:{knowledgeId}` | RLock | 知识库文档导入锁：同一知识库的导入判重与写入串行 |

### 5.2 Milvus 向量集合

- 分段向量存于向量库（Milvus / Qdrant / Redis，按嵌入模型构建），文档 metadata 带 `knowledgeId`；检索用 `FilterExpressionBuilder` 按知识库编号过滤。
- MySQL 只存文档原文、`chunk_count` 与处理状态 `process_status`；向量 ID 由 Milvus 管理。

### 5.3 本地文件系统（SKILL）

- SKILL 文件树存 `ai1_skill_file`（`parent_id` 目录树），运行时由 `tool/skill/AiSkillToolCallback` 物化到本地目录后交给模型执行。
- `SKILL.md` 为入口，`scripts/`、`reference/` 为固定目录，节点增删改受 `AiSkillFileController` 约束。
