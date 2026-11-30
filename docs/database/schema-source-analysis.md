# 表结构来源分析（schema-source-analysis）

> 由 `python tools/sql-generator/sqltool.py gen-docs` 生成（结论性文字为人工核对后写入），请勿手工修改。

## 1. 结论

- 六个模块共 **136 张表、1371 个业务字段**，全部由本次生成的 `script/sql/*/2026_11_27-*-create_table.sql` 建表；基线 `script/sql/ruoyi-vue-pro.sql` 只含 system / infra 表，不含这六个模块的任何表。
- **没有与当前代码版本匹配的官方 MySQL SQL**。上游公开仓库 v2.0.0 起的 `sql/mysql/ruoyi-vue-pro.sql` 只保留 system / infra 表；AI 模块在所有 tag 里都没有 MySQL SQL；IM 只有 H2 测试 DDL；AI1 不是上游模块。
- 结构依据的分布：78 张表有模块测试 DDL，58 张表只有 Entity；28 张表另有旧 tag 的历史官方 DDL 作参照。
- 共 173 个二级索引（全部有 DDL、唯一键依赖或 Mapper 查询证据）；53 个由 Jackson / 支付配置 TypeHandler 序列化的列里，41 个用原生 JSON 类型，其余按测试 DDL 存为 VARCHAR 或 MEDIUMTEXT；仍有 **33 列待确认**，基本都是只有 Entity、没有长度依据的长文本列，清单见 [schema-diff-report.md](schema-diff-report.md)。
- 原有基线 `ruoyi-vue-pro.sql`、`quartz.sql` 未被修改；业务 Entity、Mapper、XML、Service、Controller 未被修改。

## 2. 来源优先级与本项目中的可用性

| 优先级 | 来源 | 本项目中的实际情况 | 本次用法 |
|---|---|---|---|
| 1 | 版本匹配的官方公开 SQL | 不存在：公开仓库 v2.0.0 及之后的 `ruoyi-vue-pro.sql` 只含 system / infra；AI 模块任何 tag 都没有 MySQL SQL；IM 只有 H2 测试 DDL；AI1 非上游模块 | 未使用 |
| 2 | 项目已有 MySQL SQL | `script/sql/ruoyi-vue-pro.sql`（基线）只有 system / infra / yudao_demo 表；`backend/sql/*.sql` 属于另一套业务库（region、users、mall_order 等），表名与六个模块都不匹配；计划提到的 `backend/sql/mall_backup.sql` 在 HEAD 和工作区都不存在 | 只复用基线，不覆盖 |
| 3 | 模块测试 `create_tables.sql` | 80 张表（H2 方言），另有 2 张没有对应的 Entity | 列类型、长度、注释的主要依据 |
| 4 | DO / 父类 / MyBatis-Plus 注解 | 136 个 DO | 列名、Java 类型、TypeHandler、租户与审计字段 |
| 5 | Mapper / Mapper XML | 六个模块共 9 个 XML，全部是统计或分销查询，没有写操作 | 索引的查询证据 |
| 6 | Service / Controller / 请求对象 | 校验注解（`@Size`、`@NotNull`）、实际赋值代码 | 长度约束、可空性、唯一键证据 |
| 7 | 备份 SQL | 无可用的模块备份 SQL | 未使用 |

## 3. 各模块来源统计

| 模块 | 表数 | 业务字段数 | 有测试 DDL | 仅 Entity | 有历史官方 DDL | 二级索引 |
|---|---|---|---|---|---|---|
| AI | 34 | 431 | 6 | 28 | 0 | 56 |
| AI1-SpringAI | 11 | 65 | 11 | 0 | 0 | 8 |
| IM | 17 | 129 | 17 | 0 | 0 | 26 |
| Mall | 49 | 518 | 28 | 21 | 4 | 53 |
| Member | 11 | 72 | 6 | 5 | 11 | 9 |
| Pay | 14 | 156 | 10 | 4 | 13 | 21 |

## 4. 逐列判定规则

每个业务列按下面的证据链取值，取到即止：**人工确认（`spec/ddl.json`）→ 测试 DDL → 历史官方 DDL（旧 tag）→ 请求对象长度约束 → 同名列参照 → 项目规范 → 默认值（标记待确认）**。

类型依据的分布（列数）：Entity 类型映射 + 测试DDL 486；Entity 类型映射 303；测试DDL 209；同名参照 96；人工确认（spec） 79；请求对象长度约束 74；Entity 类型映射 + 历史官方DDL 53；TypeHandler 序列化格式 41；历史官方DDL 20；默认值 10。

可空性依据的分布（列数）：无依据，默认可空 709；测试DDL为NOT NULL但无默认值佐证，取可空 274；测试DDL 146；测试DDL+历史官方DDL 92；人工确认（spec） 79；历史官方DDL 71。

| 规则 | 做法 | 原因 |
|---|---|---|
| Java 类型映射 | Long→BIGINT，Integer→INT，Boolean→BIT(1)，LocalDateTime→DATETIME，LocalDate→DATE，LocalTime→TIME，Double→DOUBLE（测试 DDL 为 decimal 时保留 DECIMAL(p,s)） | 与基线 system / infra 表保持一致 |
| 测试 DDL 类型收窄 | tinyint / bigint / number 统一为 INT；测试 DDL 为 int 而 Entity 为 Long 的放宽为 BIGINT | Entity 类型是最终读写方，以它为准 |
| 字符串长度 | 测试 DDL 的 varchar(n) 直接采用；没有测试 DDL 时依次取历史官方 DDL、请求对象 `@Size(max)`、其它表同名列；`remark` 取项目规范的 VARCHAR(500)；都没有依据时默认 VARCHAR(255) 或 VARCHAR(1000) 并标记待确认 | 不凭 Java 字段类型猜长度 |
| 长文本 | 测试 DDL 为 text / clob / mediumtext → MEDIUMTEXT，longtext → LONGTEXT；请求对象上限超过 16383 的取 MEDIUMTEXT | MySQL varchar 上限 16383 字符 |
| JSON 列 | JacksonTypeHandler / PayClientConfigTypeHandler 序列化的列：有测试 DDL 按测试 DDL（varchar(n) 或 MEDIUMTEXT），没有的取原生 JSON 类型；JSON 列不设默认值 | 列表型 TypeHandler（逗号拼接）按字符串处理，不当 JSON |
| 可空性 | 默认可空；只有测试 DDL 为 NOT NULL 且带默认值、或历史官方 DDL 为 NOT NULL、或人工确认时才 NOT NULL | MyBatis-Plus 插入时忽略 null 字段，照搬无默认值的 NOT NULL 会让 INSERT 失败（例如 `trade_order.coupon_id`、`trade_order.logistics_id`） |
| 默认值 | spec > 测试 DDL > 历史官方 DDL；bit / 布尔写法转成 `b'0'` / `b'1'` | 兼容 MySQL 8 |
| 注释 | spec > Entity javadoc > 测试 DDL > 历史官方 DDL | 与代码保持一致 |
| 索引 | 普通索引以 `tenant_id` 开头，命名 `idx_<列>`；唯一键只在有唯一键异常依赖或测试 DDL 约束时创建 | 租户过滤后的查询都能用上索引 |
| H2 语法 | `IDENTITY` / 自增、双引号标识符、`CLOB`、`TIMESTAMP` 默认值等全部改写为 MySQL 语法 | 不把测试 SQL 原样当正式 SQL |

## 5. Jackson / 支付配置 TypeHandler 序列化的列（53 个）

由 Jackson 或支付渠道配置的 TypeHandler 序列化的列：`family == "json"` 的 53 列，其中 41 列为原生 JSON 类型（MySQL 侧校验 JSON 合法性），其余按测试 DDL 存为 VARCHAR 或 MEDIUMTEXT：`ai_chat_message.web_search_pages`、`ai_drama_audio.storyboard_ids`、`ai_drama_canvas.document`、`ai_drama_character_appearance.image_urls`、`ai_drama_character_appearance.image_descriptions`、`ai_drama_character_appearance.previous_image_urls`、`ai_drama_character_appearance.previous_descriptions`、`ai_drama_character.personality_tags`、`ai_drama_director.document`、`ai_drama_location.available_slots`、`ai_drama_location.descriptions`、`ai_drama_location.image_urls`、`ai_drama_location.image_descriptions`、`ai_drama_location.previous_image_urls`、`ai_drama_location.previous_descriptions`、`ai_drama_project.storyboard_skill_ids`、`ai_drama_project.compose_videos`、`ai_drama_storyboard.photography_rules`、`ai_drama_storyboard.acting_notes`、`ai_drama_storyboard.dialogues`、`ai_drama_storyboard.characters`、`ai_drama_storyboard.visual_asset_ids`、`ai_drama_storyboard.continuity`、`ai_drama_video_submission.previous_video`、`ai_drama_visual_asset.reference_images`、`ai_image.input_images`、`ai_image.options`、`ai_image.midjourney_options`、`ai_image.seedream_options`、`ai_model.reasoning_config`、`ai_ppt.slides`、`ai_request_log.response_metadata`、`ai_video.options`、`ai_video.input_urls`、`ai_write.scene_params`、`ai1_mcp.headers`、`ai1_provider.headers`、`product_comment.sku_properties`、`product_comment.pic_urls`、`product_sku.properties`、`product_spu.slider_pic_urls`、`promotion_reward_activity.rules`、`promotion_seckill_config.slider_pic_urls`、`trade_after_sale.apply_pic_urls`、`trade_after_sale.properties`、`trade_config.after_sale_refund_reasons`、`trade_config.after_sale_return_reasons`、`trade_config.brokerage_poster_urls`、`trade_order.give_coupon_template_counts`、`trade_order_item.properties`、`pay_channel.config`、`pay_order_extension.channel_extras`、`pay_transfer.channel_extras`

## 6. 历史官方 DDL 来源

来自公开仓库旧 tag 的 MySQL 建表语句，只用于逐列参照类型、长度、NOT NULL、默认值、注释；取表时的列定义未做任何修改，当前代码新增的列以 Entity 为准。

| 文件 | SHA-1 |
|---|---|
| `ruoyi-vue-pro__v1.7.3/sql/mysql/ruoyi-vue-pro.sql` | `3dfd9ea5a70a2b0b144875dbc261d52843450278` |
| `ruoyi-vue-pro__v1.8.1/sql/mysql/pay_wallet.sql` | `e635db9203b12c16ff802dd89998a9225dc1ce2a` |
| `ruoyi-vue-pro__v1.8.2/sql/mysql/brokerage.sql` | `46c7d7c61ff7ef0bac582275cee36f018bf95f1d` |
| `ruoyi-vue-pro__v1.8.3/sql/mysql/pay_wallet.sql` | `141f3a28a955fe186f8a318b35fda4e956730256` |
| `ruoyi-vue-pro__v1.8.3/sql/mysql/ruoyi-vue-pro.sql` | `9f7106f09d235b1c0318b521ddfe8321f66de123` |


覆盖的表：v1.7.3（8 张）：pay_app、pay_channel、pay_demo_order、pay_notify_log、pay_notify_task、pay_order、pay_order_extension、pay_refund；v1.8.1（2 张）：pay_wallet、pay_wallet_transaction；v1.8.2（4 张）：trade_brokerage_record、trade_brokerage_user、trade_brokerage_withdraw、trade_config；v1.8.3（3 张）：pay_transfer、pay_wallet_recharge、pay_wallet_recharge_package；v1.8.3（11 张）：member_address、member_config、member_experience_record、member_group、member_level、member_level_record、member_point_record、member_sign_in_config、member_sign_in_record、member_tag、member_user

## 7. 逐表来源明细

| 模块 | 表名 | DO | 测试 DDL | 历史官方 DDL | 类型依据（列数） | 待确认列数 |
|---|---|---|---|---|---|---|
| AI | `ai_api_key` | `AiApiKeyDO.java` | 无 | 无 | 同名参照 3；请求对象长度约束 1；Entity 类型映射 1 | 0 |
| AI | `ai_asr` | `AiAsrDO.java` | 无 | 无 | Entity 类型映射 4；同名参照 4；冗余自 ai_model.name（请求对象 @Size 1；取自文件 URL 的文件名部分（AiAsrServiceImpl） 1；识别结果全文，长度不定；同类列 ai_write.generated_content 1 | 1 |
| AI | `ai_chat_conversation` | `AiChatConversationDO.java` | 无 | 无 | Entity 类型映射 8；请求对象长度约束 1；同名参照 1；系统提示词，请求对象未限制长度 1 | 1 |
| AI | `ai_chat_message` | `AiChatMessageDO.java` | 无 | 无 | Entity 类型映射 9；同名参照 2；Spring AI MessageType 枚举 1；请求对象长度约束 1；模型推理过程文本，请求对象未限制长度 1；知识库段落编号列表（LongListTypeHandler 逗号拼接） 1；TypeHandler 序列化格式 1；URL 列表（StringListTypeHandler），同类列 product_comment.pic_urls 测试DDL为 varchar 1 | 2 |
| AI | `ai_chat_role` | `AiChatRoleDO.java` | 无 | 无 | Entity 类型映射 5；请求对象长度约束 2；同名参照 2；编号列表，同表 skill_ids 取自 ai1_agent.skill_ids 测试DDL varchar 2；默认值 1；系统提示词，请求对象未限制长度 1；MCP client 名称列表（StringListTypeHandler） 1 | 3 |
| AI | `ai_drama_audio` | `AiDramaAudioDO.java` | 无 | 无 | Entity 类型映射 8；请求对象长度约束 4；TypeHandler 序列化格式 1 | 0 |
| AI | `ai_drama_canvas` | `AiDramaCanvasDO.java` | 无 | 无 | Entity 类型映射 2；TypeHandler 序列化格式 1 | 0 |
| AI | `ai_drama_character` | `AiDramaCharacterDO.java` | 无 | 无 | 请求对象长度约束 8；Entity 类型映射 4；枚举 AiDramaCharacterRoleLevelEnum，取值 S / A / B / C / D 1；TypeHandler 序列化格式 1 | 0 |
| AI | `ai_drama_character_appearance` | `AiDramaCharacterAppearanceDO.java` | 无 | 无 | Entity 类型映射 5；请求对象长度约束 4；TypeHandler 序列化格式 4；同名参照 1 | 0 |
| AI | `ai_drama_director` | `AiDramaDirectorDO.java` | 无 | 无 | Entity 类型映射 2；AiDramaDirectorSaveReqVO.nodeId @Pattern 1；TypeHandler 序列化格式 1 | 0 |
| AI | `ai_drama_location` | `AiDramaLocationDO.java` | 无 | 无 | TypeHandler 序列化格式 6；Entity 类型映射 5；请求对象长度约束 5；同名参照 1 | 0 |
| AI | `ai_drama_motion_reference` | `AiDramaMotionReferenceDO.java` | 无 | 无 | Entity 类型映射 2；请求对象长度约束 2 | 0 |
| AI | `ai_drama_project` | `AiDramaProjectDO.java` | 无 | 无 | Entity 类型映射 13；请求对象长度约束 3；TypeHandler 序列化格式 2；枚举 AiDramaAspectRatioEnum，最长 21:9 1；同模块 task_id 的请求对象长度约束为 128 1；文件地址，同模块 file_url 的请求对象长度约束为 1024 1；同义列 error_message 取 varchar 1 | 0 |
| AI | `ai_drama_script` | `AiDramaScriptDO.java` | 无 | 无 | 请求对象长度约束 5；Entity 类型映射 3；创作资料原文，请求对象未限制长度 1；世界观设定文本，请求对象未限制长度 1 | 2 |
| AI | `ai_drama_storyboard` | `AiDramaStoryboardDO.java` | 无 | 无 | Entity 类型映射 8；请求对象长度约束 7；TypeHandler 序列化格式 6；文件地址，同模块 file_url 的请求对象长度约束为 1024 2；剧本片段原文，请求对象未限制长度 1；画面描述文本，请求对象未限制长度 1；冗余自 ai_model.model 1；同名参照 1 | 2 |
| AI | `ai_drama_video_submission` | `AiDramaVideoSubmissionDO.java` | 无 | 无 | Entity 类型映射 4；同名参照 3；文件地址，同模块 file_url 的请求对象长度约束为 1024 3；AiDramaStoryboardServiceImpl.buildParametersHash 1；请求对象长度约束 1；TypeHandler 序列化格式 1 | 0 |
| AI | `ai_drama_visual_asset` | `AiDramaVisualAssetDO.java` | 无 | 无 | Entity 类型映射 6；请求对象长度约束 3；同名参照 2；TypeHandler 序列化格式 1；文件地址，同模块 file_url 的请求对象长度约束为 1024 1；AiDramaStoryboardServiceImpl.buildFrameSourceHash 1 | 0 |
| AI | `ai_image` | `AiImageDO.java` | 无 | 无 | Entity 类型映射 11；TypeHandler 序列化格式 4；同名参照 4；请求对象长度约束 3 | 0 |
| AI | `ai_knowledge` | `AiKnowledgeDO.java` | 无 | 无 | Entity 类型映射 4；请求对象长度约束 2；冗余自 ai_model.model 1 | 0 |
| AI | `ai_knowledge_document` | `AiKnowledgeDocumentDO.java` | 无 | 无 | Entity 类型映射 6；请求对象长度约束 2；同名参照 1 | 0 |
| AI | `ai_knowledge_segment` | `AiKnowledgeSegmentDO.java` | 无 | 无 | Entity 类型映射 6；请求对象长度约束 1；向量库文档 ID（UUID 36 位），空串 VECTOR_ID_EMPTY 表示未写入 1 | 0 |
| AI | `ai_mind_map` | `AiMindMapDO.java` | 无 | 无 | Entity 类型映射 5；同名参照 4；请求对象长度约束 1；模型生成内容，同类列 ai_write.generated_content 1 | 0 |
| AI | `ai_model` | `AiModelDO.java` | 无 | 无 | Entity 类型映射 7；请求对象长度约束 3；同名参照 2；枚举 AiModelInputModalityEnum（text / image / video）的列表（StringListTypeHandler） 1；TypeHandler 序列化格式 1 | 0 |
| AI | `ai_music` | `AiMusicDO.java` | 无 | 无 | Entity 类型映射 13；请求对象长度约束 6；同名参照 4；视频地址，同模块 file_url 的请求对象长度约束为 1024 1；供应商歌曲编号，Suno clip id 为 UUID（示例 5d1be7c0） 1 | 0 |
| AI | `ai_ocr` | `AiOcrDO.java` | 无 | 无 | Entity 类型映射 4；同名参照 3；冗余自 ai_model.name（请求对象 @Size 1；取自文件 URL 的文件名部分（AiOcrServiceImpl） 1；文件地址，同模块 file_url 的请求对象长度约束为 1024 1；识别结果全文，长度不定；同类列 ai_write.generated_content 1 | 1 |
| AI | `ai_ppt` | `AiPptDO.java` | `yudao-module-ai` | 无 | Entity 类型映射 + 测试DDL 11；测试DDL 8 | 0 |
| AI | `ai_request_log` | `AiRequestLogDO.java` | `yudao-module-ai` | 无 | Entity 类型映射 + 测试DDL 11；测试DDL 5 | 0 |
| AI | `ai_skill` | `AiSkillDO.java` | `yudao-module-ai` | 无 | 测试DDL 4；Entity 类型映射 + 测试DDL 1 | 0 |
| AI | `ai_skill_file` | `AiSkillFileDO.java` | `yudao-module-ai` | 无 | Entity 类型映射 + 测试DDL 6；测试DDL 3 | 0 |
| AI | `ai_speech` | `AiSpeechDO.java` | `yudao-module-ai` | 无 | 测试DDL 8；Entity 类型映射 + 测试DDL 7 | 0 |
| AI | `ai_tool` | `AiToolDO.java` | 无 | 无 | 请求对象长度约束 2；Entity 类型映射 1 | 0 |
| AI | `ai_video` | `AiVideoDO.java` | 无 | 无 | Entity 类型映射 9；请求对象长度约束 5；同名参照 3；TypeHandler 序列化格式 2；枚举 AiVideoModeEnum，最长 first_last 1；文件地址，同模块 file_url 的请求对象长度约束为 1024 1 | 0 |
| AI | `ai_workflow` | `AiWorkflowDO.java` | 无 | 无 | 请求对象长度约束 2；同名参照 1；工作流模型 JSON 文本（String 字段），请求对象未限制长度 1；Entity 类型映射 1 | 1 |
| AI | `ai_write` | `AiWriteDO.java` | `yudao-module-ai` | 无 | Entity 类型映射 + 测试DDL 10；测试DDL 8 | 0 |
| AI1-SpringAI | `ai1_agent` | `Ai1AgentDO.java` | `yudao-module-ai1-springai` | 无 | 测试DDL 6；Entity 类型映射 + 测试DDL 4 | 0 |
| AI1-SpringAI | `ai1_knowledge_base` | `Ai1KnowledgeBaseDO.java` | `yudao-module-ai1-springai` | 无 | Entity 类型映射 + 测试DDL 6；测试DDL 2 | 0 |
| AI1-SpringAI | `ai1_knowledge_document` | `Ai1KnowledgeDocumentDO.java` | `yudao-module-ai1-springai` | 无 | Entity 类型映射 + 测试DDL 3；测试DDL 2 | 0 |
| AI1-SpringAI | `ai1_mcp` | `Ai1McpDO.java` | `yudao-module-ai1-springai` | 无 | 测试DDL 6；Entity 类型映射 + 测试DDL 1 | 0 |
| AI1-SpringAI | `ai1_memory` | `Ai1MemoryDO.java` | `yudao-module-ai1-springai` | 无 | Entity 类型映射 + 测试DDL 3；测试DDL 1 | 0 |
| AI1-SpringAI | `ai1_model` | `Ai1ModelDO.java` | `yudao-module-ai1-springai` | 无 | Entity 类型映射 + 测试DDL 3；测试DDL 2 | 0 |
| AI1-SpringAI | `ai1_provider` | `Ai1ProviderDO.java` | `yudao-module-ai1-springai` | 无 | 测试DDL 5；Entity 类型映射 + 测试DDL 1 | 0 |
| AI1-SpringAI | `ai1_session` | `Ai1SessionDO.java` | `yudao-module-ai1-springai` | 无 | Entity 类型映射 + 测试DDL 2；测试DDL 1 | 0 |
| AI1-SpringAI | `ai1_session_message` | `Ai1SessionMessageDO.java` | `yudao-module-ai1-springai` | 无 | 测试DDL 3；Entity 类型映射 + 测试DDL 2 | 0 |
| AI1-SpringAI | `ai1_skill` | `Ai1SkillDO.java` | `yudao-module-ai1-springai` | 无 | 测试DDL 3；Entity 类型映射 + 测试DDL 1 | 0 |
| AI1-SpringAI | `ai1_skill_file` | `Ai1SkillFileDO.java` | `yudao-module-ai1-springai` | 无 | Entity 类型映射 + 测试DDL 5；测试DDL 3 | 0 |
| IM | `im_channel` | `ImChannelDO.java` | `yudao-module-im` | 无 | 测试DDL 3；Entity 类型映射 + 测试DDL 2 | 0 |
| IM | `im_channel_material` | `ImChannelMaterialDO.java` | `yudao-module-im` | 无 | 测试DDL 5；Entity 类型映射 + 测试DDL 2 | 0 |
| IM | `im_channel_message` | `ImChannelMessageDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 4；测试DDL 2 | 0 |
| IM | `im_conversation_read` | `ImConversationReadDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 5 | 0 |
| IM | `im_face_pack` | `ImFacePackDO.java` | `yudao-module-im` | 无 | 测试DDL 2；Entity 类型映射 + 测试DDL 2 | 0 |
| IM | `im_face_pack_item` | `ImFacePackItemDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 5；测试DDL 2 | 0 |
| IM | `im_face_user_item` | `ImFaceUserItemDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 4；测试DDL 2 | 0 |
| IM | `im_friend` | `ImFriendDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 9；测试DDL 1 | 0 |
| IM | `im_friend_request` | `ImFriendRequestDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 5；测试DDL 3 | 0 |
| IM | `im_group` | `ImGroupDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 7；测试DDL 5 | 0 |
| IM | `im_group_member` | `ImGroupMemberDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 10；测试DDL 2 | 0 |
| IM | `im_group_message` | `ImGroupMessageDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 6；测试DDL 4 | 0 |
| IM | `im_group_request` | `ImGroupRequestDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 7；测试DDL 2 | 0 |
| IM | `im_private_message` | `ImPrivateMessageDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 6；测试DDL 2 | 0 |
| IM | `im_rtc_call` | `ImRtcCallDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 9；测试DDL 1 | 0 |
| IM | `im_rtc_participant` | `ImRtcParticipantDO.java` | `yudao-module-im` | 无 | Entity 类型映射 + 测试DDL 7；测试DDL 1 | 0 |
| IM | `im_sensitive_word` | `ImSensitiveWordDO.java` | `yudao-module-im` | 无 | 测试DDL 1；Entity 类型映射 + 测试DDL 1 | 0 |
| Mall-Product | `product_brand` | `ProductBrandDO.java` | `yudao-module-mall/yudao-module-product` | 无 | 测试DDL 3；Entity 类型映射 + 测试DDL 2 | 0 |
| Mall-Product | `product_browse_history` | `ProductBrowseHistoryDO.java` | 无 | 无 | Entity 类型映射 3 | 0 |
| Mall-Product | `product_category` | `ProductCategoryDO.java` | `yudao-module-mall/yudao-module-product` | 无 | Entity 类型映射 + 测试DDL 3；测试DDL 2 | 0 |
| Mall-Product | `product_comment` | `ProductCommentDO.java` | `yudao-module-mall/yudao-module-product` | 无 | Entity 类型映射 + 测试DDL 13；测试DDL 8 | 0 |
| Mall-Product | `product_favorite` | `ProductFavoriteDO.java` | 无 | 无 | Entity 类型映射 2 | 0 |
| Mall-Product | `product_property` | `ProductPropertyDO.java` | `yudao-module-mall/yudao-module-product` | 无 | 测试DDL 2 | 0 |
| Mall-Product | `product_property_value` | `ProductPropertyValueDO.java` | `yudao-module-mall/yudao-module-product` | 无 | 测试DDL 2；Entity 类型映射 + 测试DDL 1 | 0 |
| Mall-Product | `product_sku` | `ProductSkuDO.java` | `yudao-module-mall/yudao-module-product` | 无 | Entity 类型映射 + 测试DDL 8；测试DDL 3；Entity 类型映射 2 | 0 |
| Mall-Product | `product_spu` | `ProductSpuDO.java` | `yudao-module-mall/yudao-module-product` | 无 | Entity 类型映射 + 测试DDL 15；测试DDL 7 | 0 |
| Mall-Promotion | `promotion_article` | `ArticleDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 7；同名参照 4；默认值 1 | 1 |
| Mall-Promotion | `promotion_article_category` | `ArticleCategoryDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | 同名参照 2；Entity 类型映射 + 测试DDL 2 | 0 |
| Mall-Promotion | `promotion_banner` | `BannerDO.java` | 无 | 无 | Entity 类型映射 4；同名参照 3；默认值 1 | 1 |
| Mall-Promotion | `promotion_bargain_activity` | `BargainActivityDO.java` | 无 | 无 | Entity 类型映射 14；同名参照 1 | 0 |
| Mall-Promotion | `promotion_bargain_help` | `BargainHelpDO.java` | 无 | 无 | Entity 类型映射 4 | 0 |
| Mall-Promotion | `promotion_bargain_record` | `BargainRecordDO.java` | 无 | 无 | Entity 类型映射 9 | 0 |
| Mall-Promotion | `promotion_combination_activity` | `CombinationActivityDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 9；同名参照 1 | 0 |
| Mall-Promotion | `promotion_combination_product` | `CombinationProductDO.java` | 无 | 无 | Entity 类型映射 7 | 0 |
| Mall-Promotion | `promotion_combination_record` | `CombinationRecordDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 15；同名参照 4 | 0 |
| Mall-Promotion | `promotion_coupon` | `CouponDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 14；同名参照 1；商品范围 SPU 编号列表（LongListTypeHandler） 1 | 1 |
| Mall-Promotion | `promotion_coupon_template` | `CouponTemplateDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 17；同名参照 2；商品范围 SPU 编号列表（LongListTypeHandler） 1 | 1 |
| Mall-Promotion | `promotion_discount_activity` | `DiscountActivityDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 3；同名参照 2 | 0 |
| Mall-Promotion | `promotion_discount_product` | `DiscountProductDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 9；冗余自 promotion_discount_activity.name（varchar 1 | 0 |
| Mall-Promotion | `promotion_diy_page` | `DiyPageDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | 同名参照 2；Entity 类型映射 + 测试DDL 1；URL 列表（StringListTypeHandler），同类列 product_comment.pic_urls 测试DDL为 varchar 1；JSON 格式的页面属性（String 字段），请求对象未限制长度 1 | 1 |
| Mall-Promotion | `promotion_diy_template` | `DiyTemplateDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | 同名参照 2；Entity 类型映射 + 测试DDL 2；URL 列表（StringListTypeHandler），同类列 product_comment.pic_urls 测试DDL为 varchar 1；JSON 格式的模板属性（String 字段），请求对象未限制长度 1 | 1 |
| Mall-Promotion | `promotion_kefu_conversation` | `KeFuConversationDO.java` | 无 | 无 | Entity 类型映射 7；冗余自 promotion_kefu_message.content（varchar 1 | 0 |
| Mall-Promotion | `promotion_kefu_message` | `KeFuMessageDO.java` | 无 | 无 | Entity 类型映射 7；同名参照 1 | 0 |
| Mall-Promotion | `promotion_point_activity` | `PointActivityDO.java` | 无 | 无 | Entity 类型映射 5；同名参照 1 | 0 |
| Mall-Promotion | `promotion_point_product` | `PointProductDO.java` | 无 | 无 | Entity 类型映射 8 | 0 |
| Mall-Promotion | `promotion_reward_activity` | `RewardActivityDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 5；同名参照 2；商品范围 SPU 编号列表（LongListTypeHandler） 1；TypeHandler 序列化格式 1 | 1 |
| Mall-Promotion | `promotion_seckill_activity` | `SeckillActivityDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | Entity 类型映射 + 测试DDL 9；同名参照 2；秒杀时段编号列表（LongListTypeHandler） 1 | 1 |
| Mall-Promotion | `promotion_seckill_config` | `SeckillConfigDO.java` | `yudao-module-mall/yudao-module-promotion` | 无 | 时间点字符串 HH:mm:ss（SeckillConfigBaseVO 示例 16:00:00） 2；同名参照 1；TypeHandler 序列化格式 1；Entity 类型映射 + 测试DDL 1 | 0 |
| Mall-Promotion | `promotion_seckill_product` | `SeckillProductDO.java` | 无 | 无 | Entity 类型映射 8；冗余自 promotion_seckill_activity.config_ids 1 | 1 |
| Mall-Statistics | `product_statistics` | `ProductStatisticsDO.java` | 无 | 无 | Entity 类型映射 12 | 0 |
| Mall-Statistics | `trade_statistics` | `TradeStatisticsDO.java` | 无 | 无 | Entity 类型映射 12 | 0 |
| Mall-Trade | `trade_after_sale` | `AfterSaleDO.java` | `yudao-module-mall/yudao-module-trade` | 无 | Entity 类型映射 + 测试DDL 17；默认值 5；同名参照 4；TypeHandler 序列化格式 2 | 5 |
| Mall-Trade | `trade_after_sale_log` | `AfterSaleLogDO.java` | `yudao-module-mall/yudao-module-trade` | 无 | Entity 类型映射 + 测试DDL 5；Entity 类型映射 1；同名参照 1 | 0 |
| Mall-Trade | `trade_brokerage_record` | `BrokerageRecordDO.java` | `yudao-module-mall/yudao-module-trade` | v1.8.2 | Entity 类型映射 + 测试DDL 9；历史官方DDL 3 | 0 |
| Mall-Trade | `trade_brokerage_user` | `BrokerageUserDO.java` | `yudao-module-mall/yudao-module-trade` | v1.8.2 | Entity 类型映射 + 测试DDL 5；Entity 类型映射 1 | 0 |
| Mall-Trade | `trade_brokerage_withdraw` | `BrokerageWithdrawDO.java` | `yudao-module-mall/yudao-module-trade` | v1.8.2 | Entity 类型映射 + 测试DDL 7；历史官方DDL 5；同名参照 2；Entity 类型映射 2；同义列 pay_transfer.channel_code 测试DDL为 varchar 1；同义列 pay_transfer.channel_error_msg 测试DDL为 varchar 1 | 0 |
| Mall-Trade | `trade_cart` | `CartDO.java` | 无 | 无 | Entity 类型映射 5 | 0 |
| Mall-Trade | `trade_config` | `TradeConfigDO.java` | 无 | v1.8.2 | Entity 类型映射 + 历史官方DDL 7；Entity 类型映射 4；TypeHandler 序列化格式 3；历史官方DDL 1 | 0 |
| Mall-Trade | `trade_delivery_express` | `DeliveryExpressDO.java` | `yudao-module-mall/yudao-module-trade` | 无 | 同名参照 2；Entity 类型映射 + 测试DDL 2；图片地址，同义列 pic_url 测试DDL为 varchar 1 | 0 |
| Mall-Trade | `trade_delivery_express_template` | `DeliveryExpressTemplateDO.java` | 无 | 无 | Entity 类型映射 2；同名参照 1 | 0 |
| Mall-Trade | `trade_delivery_express_template_charge` | `DeliveryExpressTemplateChargeDO.java` | 无 | 无 | Entity 类型映射 6；配送区域编号列表（IntegerListTypeHandler） 1 | 1 |
| Mall-Trade | `trade_delivery_express_template_free` | `DeliveryExpressTemplateFreeDO.java` | 无 | 无 | Entity 类型映射 3；配送区域编号列表（IntegerListTypeHandler） 1 | 1 |
| Mall-Trade | `trade_delivery_pick_up_store` | `DeliveryPickUpStoreDO.java` | 无 | 无 | Entity 类型映射 6；同名参照 3；门店手机 @Mobile；同义列 member_address.mobile 测试DDL为 varchar 1；图片地址，同义列 pic_url 测试DDL为 varchar 1；管理员编号列表（LongListTypeHandler） 1 | 1 |
| Mall-Trade | `trade_order` | `TradeOrderDO.java` | `yudao-module-mall/yudao-module-trade` | 无 | Entity 类型映射 + 测试DDL 40；同名参照 3；默认值 2；同义列 pay_order.channel_code 测试DDL为 varchar 1；收件人冗余自会员地址（member_address.name varchar 1；收件人手机冗余自会员地址（member_address.mobile varchar 1；收件地址冗余自会员地址（member_address.detail_address varchar 1；TradeOrderUpdateServiceImpl 生成 8 位数字核销码，留余量取 16 1；TypeHandler 序列化格式 1；赠送的优惠劵编号列表（LongListTypeHandler） 1 | 3 |
| Mall-Trade | `trade_order_item` | `TradeOrderItemDO.java` | `yudao-module-mall/yudao-module-trade` | 无 | Entity 类型映射 + 测试DDL 19；同名参照 2；TypeHandler 序列化格式 1 | 0 |
| Mall-Trade | `trade_order_log` | `TradeOrderLogDO.java` | 无 | 无 | Entity 类型映射 6；同名参照 1 | 0 |
| Member | `member_address` | `MemberAddressDO.java` | `yudao-module-member` | v1.8.3 | Entity 类型映射 + 测试DDL 3；测试DDL 3 | 0 |
| Member | `member_config` | `MemberConfigDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 4 | 0 |
| Member | `member_experience_record` | `MemberExperienceRecordDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 4；历史官方DDL 3 | 0 |
| Member | `member_group` | `MemberGroupDO.java` | `yudao-module-member` | v1.8.3 | 历史官方DDL 2；Entity 类型映射 + 测试DDL 1 | 0 |
| Member | `member_level` | `MemberLevelDO.java` | `yudao-module-member` | v1.8.3 | Entity 类型映射 + 测试DDL 4；历史官方DDL 3 | 0 |
| Member | `member_level_record` | `MemberLevelRecordDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 6；历史官方DDL 2 | 0 |
| Member | `member_point_record` | `MemberPointRecordDO.java` | `yudao-module-member` | v1.8.3 | Entity 类型映射 + 测试DDL 4；测试DDL 3 | 0 |
| Member | `member_sign_in_config` | `MemberSignInConfigDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 4 | 0 |
| Member | `member_sign_in_record` | `MemberSignInRecordDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 3；Entity 类型映射 1 | 0 |
| Member | `member_tag` | `MemberTagDO.java` | `yudao-module-member` | v1.8.3 | 历史官方DDL 1 | 0 |
| Member | `member_user` | `MemberUserDO.java` | `yudao-module-member` | v1.8.3 | 测试DDL 11；Entity 类型映射 + 测试DDL 10 | 0 |
| Pay | `pay_app` | `PayAppDO.java` | `yudao-module-pay` | v1.7.3 | 测试DDL 5；Entity 类型映射 + 测试DDL 1；同表 order_notify_url、refund_notify_url 测试DDL为 varchar 1 | 0 |
| Pay | `pay_channel` | `PayChannelDO.java` | `yudao-module-pay` | v1.7.3 | 测试DDL 3；Entity 类型映射 + 测试DDL 3 | 0 |
| Pay | `pay_demo_order` | `PayDemoOrderDO.java` | 无 | v1.7.3 | Entity 类型映射 + 历史官方DDL 8；历史官方DDL 1；Entity 类型映射 1；同义列 pay_order.channel_code 测试DDL为 varchar 1 | 0 |
| Pay | `pay_demo_withdraw` | `PayDemoWithdrawDO.java` | 无 | 无 | Entity 类型映射 5；同名参照 2；同义列 pay_transfer.subject（转账标题）测试DDL为 varchar 1；同义列 pay_transfer.channel_code 测试DDL为 varchar 1；同义列 pay_transfer.channel_error_msg 测试DDL为 varchar 1 | 0 |
| Pay | `pay_notify_log` | `PayNotifyLogDO.java` | `yudao-module-pay` | v1.7.3 | Entity 类型映射 + 测试DDL 3；测试DDL 1 | 0 |
| Pay | `pay_notify_task` | `PayNotifyTaskDO.java` | `yudao-module-pay` | v1.7.3 | Entity 类型映射 + 测试DDL 8；测试DDL 2；同名参照 2 | 0 |
| Pay | `pay_order` | `PayOrderDO.java` | `yudao-module-pay` | v1.7.3 | Entity 类型映射 + 测试DDL 12；测试DDL 9 | 0 |
| Pay | `pay_order_extension` | `PayOrderExtensionDO.java` | `yudao-module-pay` | v1.7.3 | 测试DDL 7；Entity 类型映射 + 测试DDL 3 | 0 |
| Pay | `pay_refund` | `PayRefundDO.java` | `yudao-module-pay` | v1.7.3 | 测试DDL 13；Entity 类型映射 + 测试DDL 9 | 0 |
| Pay | `pay_transfer` | `PayTransferDO.java` | `yudao-module-pay` | v1.8.3 | 测试DDL 14；Entity 类型映射 + 测试DDL 7 | 0 |
| Pay | `pay_wallet` | `PayWalletDO.java` | `yudao-module-pay` | v1.8.1 | Entity 类型映射 + 测试DDL 6 | 0 |
| Pay | `pay_wallet_recharge` | `PayWalletRechargeDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 14；同义列 pay_order.channel_code 测试DDL为 varchar 1 | 0 |
| Pay | `pay_wallet_recharge_package` | `PayWalletRechargePackageDO.java` | 无 | v1.8.3 | Entity 类型映射 + 历史官方DDL 3；历史官方DDL 1 | 0 |
| Pay | `pay_wallet_transaction` | `PayWalletTransactionDO.java` | `yudao-module-pay` | v1.8.1 | Entity 类型映射 + 测试DDL 4；测试DDL 3 | 0 |
