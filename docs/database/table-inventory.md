# 表清单（table-inventory）

> 由 `python tools/sql-generator/sqltool.py gen-docs` 生成，请勿手工修改。判定规则见 [schema-source-analysis.md](schema-source-analysis.md)，差异明细见 [schema-diff-report.md](schema-diff-report.md)。

## 1. 扫描范围与统计

扫描 `yudao-module-ai`、`yudao-module-ai1-springai`、`yudao-module-im`、`yudao-module-member`、`yudao-module-pay`、`yudao-module-mall/*` 六个模块下带 `@TableName` 的 DO，以及各模块 `src/test/resources/sql/create_tables.sql`。

| 模块 | 表数 | 业务字段数 | 有测试 DDL | 仅 Entity | 有历史官方 DDL | 二级索引数 |
|---|---|---|---|---|---|---|
| AI | 34 | 431 | 6 | 28 | 0 | 56 |
| AI1-SpringAI | 11 | 65 | 11 | 0 | 0 | 8 |
| IM | 17 | 129 | 17 | 0 | 0 | 26 |
| Mall | 49 | 518 | 28 | 21 | 4 | 53 |
| Member | 11 | 72 | 6 | 5 | 11 | 9 |
| Pay | 14 | 156 | 10 | 4 | 13 | 21 |
| **合计** | 136 | 1371 | 78 | 58 | 28 | 173 |

「业务字段数」不含 `id`、`tenant_id` 和 5 个审计列；每张表的列数 = 业务字段数 + 7。

## 2. 逐表清单

| 模块 | 表名 | Entity / DO | 数据来源 | 字段数 | 主键 | 租户字段 | 审计字段 | 逻辑删除 | 索引 | 关联表 | 完整性 |
|---|---|---|---|---|---|---|---|---|---|---|---|
| AI | `ai_api_key` | AiApiKeyDO | 仅 Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| AI | `ai_asr` | AiAsrDO | 仅 Entity | 18 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_model、system_users | 无任何 DDL 依据；待确认 1 列 |
| AI | `ai_chat_conversation` | AiChatConversationDO | 仅 Entity | 18 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_chat_role、ai_model、system_users | 无任何 DDL 依据；待确认 1 列 |
| AI | `ai_chat_message` | AiChatMessageDO | 仅 Entity | 24 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_chat_conversation、ai_chat_role、ai_knowledge_segment、ai_model、ai_request_log、system_users | 无任何 DDL 依据；待确认 2 列 |
| AI | `ai_chat_role` | AiChatRoleDO | 仅 Entity | 21 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_knowledge、ai_model、ai_skill、ai_tool、system_users | 无任何 DDL 依据；待确认 3 列 |
| AI | `ai_drama_audio` | AiDramaAudioDO | 仅 Entity | 20 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_drama_character、ai_drama_project、ai_drama_storyboard、ai_music | 无任何 DDL 依据 |
| AI | `ai_drama_canvas` | AiDramaCanvasDO | 仅 Entity | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引（唯一 1 个） | ai_drama_project | 无任何 DDL 依据 |
| AI | `ai_drama_character` | AiDramaCharacterDO | 仅 Entity | 21 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_drama_audio、ai_drama_project | 无任何 DDL 依据 |
| AI | `ai_drama_character_appearance` | AiDramaCharacterAppearanceDO | 仅 Entity | 21 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_drama_character、ai_model | 无任何 DDL 依据 |
| AI | `ai_drama_director` | AiDramaDirectorDO | 仅 Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引（唯一 1 个） | ai_drama_canvas、ai_drama_project | 无任何 DDL 依据 |
| AI | `ai_drama_location` | AiDramaLocationDO | 仅 Entity | 24 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_drama_project、ai_model | 无任何 DDL 依据 |
| AI | `ai_drama_motion_reference` | AiDramaMotionReferenceDO | 仅 Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_drama_project | 无任何 DDL 依据 |
| AI | `ai_drama_project` | AiDramaProjectDO | 仅 Entity | 29 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | ai_skill、system_users | 无任何 DDL 依据 |
| AI | `ai_drama_script` | AiDramaScriptDO | 仅 Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_drama_project | 无任何 DDL 依据；待确认 2 列 |
| AI | `ai_drama_storyboard` | AiDramaStoryboardDO | 仅 Entity | 34 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_drama_location、ai_drama_project、ai_drama_script、ai_drama_visual_asset、ai_model | 无任何 DDL 依据；待确认 2 列 |
| AI | `ai_drama_video_submission` | AiDramaVideoSubmissionDO | 仅 Entity | 20 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | ai_drama_project、ai_drama_storyboard、ai_model | 无任何 DDL 依据 |
| AI | `ai_drama_visual_asset` | AiDramaVisualAssetDO | 仅 Entity | 21 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 4 个二级索引 | ai_drama_project、ai_drama_storyboard、ai_model | 无任何 DDL 依据 |
| AI | `ai_image` | AiImageDO | 仅 Entity | 29 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 5 个二级索引 | ai_api_key、ai_model | 无任何 DDL 依据 |
| AI | `ai_knowledge` | AiKnowledgeDO | 仅 Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | ai_model | 无任何 DDL 依据 |
| AI | `ai_knowledge_document` | AiKnowledgeDocumentDO | 仅 Entity | 16 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_knowledge | 无任何 DDL 依据 |
| AI | `ai_knowledge_segment` | AiKnowledgeSegmentDO | 仅 Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | ai_knowledge、ai_knowledge_document | 无任何 DDL 依据 |
| AI | `ai_mind_map` | AiMindMapDO | 仅 Entity | 18 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_model、ai_request_log、system_users | 无任何 DDL 依据 |
| AI | `ai_model` | AiModelDO | 仅 Entity | 21 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_api_key | 无任何 DDL 依据 |
| AI | `ai_music` | AiMusicDO | 仅 Entity | 32 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引（唯一 1 个） | ai_api_key、ai_model、system_users | 无任何 DDL 依据 |
| AI | `ai_ocr` | AiOcrDO | 仅 Entity | 18 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_model、system_users | 无任何 DDL 依据；待确认 1 列 |
| AI | `ai_ppt` | AiPptDO | 测试 DDL + Entity | 26 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_model、system_users | 类型调整 5 列；可空性放宽 7 列 |
| AI | `ai_request_log` | AiRequestLogDO | 测试 DDL + Entity | 23 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_chat_message、ai_mind_map、ai_model、ai_write、system_users | 类型调整 3 列；可空性放宽 3 列 |
| AI | `ai_skill` | AiSkillDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 类型调整 1 列；可空性放宽 1 列 |
| AI | `ai_skill_file` | AiSkillFileDO | 测试 DDL + Entity | 16 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai_skill | 类型调整 1 列；可空性放宽 3 列 |
| AI | `ai_speech` | AiSpeechDO | 测试 DDL + Entity | 22 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai_api_key、ai_model、system_users | 类型调整 2 列；可空性放宽 9 列 |
| AI | `ai_tool` | AiToolDO | 仅 Entity | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 无任何 DDL 依据 |
| AI | `ai_video` | AiVideoDO | 仅 Entity | 28 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | ai_api_key、ai_model、system_users | 无任何 DDL 依据 |
| AI | `ai_workflow` | AiWorkflowDO | 仅 Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据；待确认 1 列 |
| AI | `ai_write` | AiWriteDO | 测试 DDL + Entity | 25 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | ai_model、ai_request_log、system_users | 类型调整 7 列；可空性放宽 5 列 |
| AI1-SpringAI | `ai1_agent` | Ai1AgentDO | 测试 DDL + Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | ai1_knowledge_base、ai1_mcp、ai1_model、ai1_provider、ai1_skill | 类型调整 1 列；可空性放宽 1 列 |
| AI1-SpringAI | `ai1_knowledge_base` | Ai1KnowledgeBaseDO | 测试 DDL + Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | ai1_model、ai1_provider | 类型调整 1 列；可空性放宽 1 列 |
| AI1-SpringAI | `ai1_knowledge_document` | Ai1KnowledgeDocumentDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai1_knowledge_base | 类型调整 1 列；可空性放宽 2 列 |
| AI1-SpringAI | `ai1_mcp` | Ai1McpDO | 测试 DDL + Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 类型调整 1 列；可空性放宽 2 列 |
| AI1-SpringAI | `ai1_memory` | Ai1MemoryDO | 测试 DDL + Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai1_agent、ai1_session_message、system_users | 可空性放宽 3 列 |
| AI1-SpringAI | `ai1_model` | Ai1ModelDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | ai1_provider | 类型调整 2 列；可空性放宽 3 列 |
| AI1-SpringAI | `ai1_provider` | Ai1ProviderDO | 测试 DDL + Entity | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 类型调整 1 列；可空性放宽 2 列 |
| AI1-SpringAI | `ai1_session` | Ai1SessionDO | 测试 DDL + Entity | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai1_agent、system_users | 可空性放宽 2 列 |
| AI1-SpringAI | `ai1_session_message` | Ai1SessionMessageDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai1_session | 类型调整 1 列；可空性放宽 3 列 |
| AI1-SpringAI | `ai1_skill` | Ai1SkillDO | 测试 DDL + Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 类型调整 1 列；可空性放宽 1 列 |
| AI1-SpringAI | `ai1_skill_file` | Ai1SkillFileDO | 测试 DDL + Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | ai1_skill | 类型调整 1 列；可空性放宽 2 列 |
| IM | `im_channel` | ImChannelDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 类型调整 1 列；可空性放宽 2 列 |
| IM | `im_channel_material` | ImChannelMaterialDO | 测试 DDL + Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | im_channel | 类型调整 1 列；可空性放宽 3 列 |
| IM | `im_channel_message` | ImChannelMessageDO | 测试 DDL + Entity | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | im_channel、im_channel_material | 可空性放宽 4 列 |
| IM | `im_conversation_read` | ImConversationReadDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引（唯一 1 个） | im_channel、im_channel_message、im_group、im_group_message、im_private_message、system_users | 类型调整 1 列；可空性放宽 5 列 |
| IM | `im_face_pack` | ImFacePackDO | 测试 DDL + Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 类型调整 1 列；可空性放宽 2 列 |
| IM | `im_face_pack_item` | ImFacePackItemDO | 测试 DDL + Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 类型调整 1 列；可空性放宽 3 列 |
| IM | `im_face_user_item` | ImFaceUserItemDO | 测试 DDL + Entity | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引（唯一 1 个） | system_users | 可空性放宽 2 列 |
| IM | `im_friend` | ImFriendDO | 测试 DDL + Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引（唯一 1 个） | system_users | 类型调整 2 列；可空性放宽 3 列 |
| IM | `im_friend_request` | ImFriendRequestDO | 测试 DDL + Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引（唯一 1 个） | system_users | 类型调整 2 列；可空性放宽 2 列 |
| IM | `im_group` | ImGroupDO | 测试 DDL + Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | system_users | 类型调整 1 列；可空性放宽 3 列 |
| IM | `im_group_member` | ImGroupMemberDO | 测试 DDL + Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引（唯一 1 个） | im_group、system_users | 类型调整 3 列；可空性放宽 3 列 |
| IM | `im_group_message` | ImGroupMessageDO | 测试 DDL + Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引（唯一 1 个） | im_group、system_users | 类型调整 2 列；可空性放宽 5 列 |
| IM | `im_group_request` | ImGroupRequestDO | 测试 DDL + Entity | 16 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引（唯一 1 个） | im_group、system_users | 类型调整 2 列；可空性放宽 2 列 |
| IM | `im_private_message` | ImPrivateMessageDO | 测试 DDL + Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引（唯一 1 个） | system_users | 类型调整 2 列；可空性放宽 5 列 |
| IM | `im_rtc_call` | ImRtcCallDO | 测试 DDL + Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | im_group、system_users | 类型调整 4 列；可空性放宽 6 列 |
| IM | `im_rtc_participant` | ImRtcParticipantDO | 测试 DDL + Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 4 个二级索引（唯一 1 个） | im_rtc_call、system_users | 类型调整 2 列；可空性放宽 6 列 |
| IM | `im_sensitive_word` | ImSensitiveWordDO | 测试 DDL + Entity | 9 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引（唯一 1 个） | — | 类型调整 1 列；可空性放宽 1 列 |
| Mall-Product | `product_brand` | ProductBrandDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 类型调整 1 列；可空性放宽 3 列 |
| Mall-Product | `product_browse_history` | ProductBrowseHistoryDO | 仅 Entity | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Product | `product_category` | ProductCategoryDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 测试 DDL 多出 big_pic_url；类型调整 1 列；可空性放宽 4 列 |
| Mall-Product | `product_comment` | ProductCommentDO | 测试 DDL + Entity | 28 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | member_user、product_sku、product_spu、system_users、trade_order、trade_order_item | 类型调整 3 列 |
| Mall-Product | `product_favorite` | ProductFavoriteDO | 仅 Entity | 9 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user、product_spu | 无任何 DDL 依据 |
| Mall-Product | `product_property` | ProductPropertyDO | 测试 DDL + Entity | 9 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 测试 DDL 多出 status |
| Mall-Product | `product_property_value` | ProductPropertyValueDO | 测试 DDL + Entity | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | product_property | 测试 DDL 多出 status |
| Mall-Product | `product_sku` | ProductSkuDO | 测试 DDL + Entity | 20 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | product_spu | 测试 DDL 多出 sub_commission_first_price、sub_commission_second_price；Entity 多出 2 列；可空性放宽 2 列 |
| Mall-Product | `product_spu` | ProductSpuDO | 测试 DDL + Entity | 29 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | TradeDeliveryExpressTemplateDO、product_brand、product_category | 类型调整 1 列；可空性放宽 13 列 |
| Mall-Promotion | `promotion_article` | ArticleDO | 测试 DDL + Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | product_spu、promotion_article_category | 可空性放宽 9 列；冲突备注 1 处；待确认 1 列 |
| Mall-Promotion | `promotion_article_category` | ArticleCategoryDO | 测试 DDL + Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 可空性放宽 3 列 |
| Mall-Promotion | `promotion_banner` | BannerDO | 仅 Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据；待确认 1 列 |
| Mall-Promotion | `promotion_bargain_activity` | BargainActivityDO | 仅 Entity | 22 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_bargain_help` | BargainHelpDO | 仅 Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | promotion_bargain_activity、promotion_bargain_record | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_bargain_record` | BargainRecordDO | 仅 Entity | 16 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | TODO、promotion_bargain_activity | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_combination_activity` | CombinationActivityDO | 测试 DDL + Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | product_spu | 测试 DDL 多出 order_user_count、success_num、total_num；可空性放宽 9 列；冲突备注 2 处 |
| Mall-Promotion | `promotion_combination_product` | CombinationProductDO | 仅 Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_combination_record` | CombinationRecordDO | 测试 DDL + Entity | 26 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | promotion_combination_activity | 可空性放宽 13 列 |
| Mall-Promotion | `promotion_coupon` | CouponDO | 测试 DDL + Entity | 23 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | member_user、promotion_coupon_template | 可空性放宽 10 列；待确认 1 列 |
| Mall-Promotion | `promotion_coupon_template` | CouponTemplateDO | 测试 DDL + Entity | 27 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 可空性放宽 9 列；待确认 1 列 |
| Mall-Promotion | `promotion_discount_activity` | DiscountActivityDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 可空性放宽 4 列 |
| Mall-Promotion | `promotion_discount_product` | DiscountProductDO | 测试 DDL + Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | product_sku、product_spu、promotion_discount_activity | 可空性放宽 8 列 |
| Mall-Promotion | `promotion_diy_page` | DiyPageDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | promotion_diy_template | 可空性放宽 1 列；待确认 1 列 |
| Mall-Promotion | `promotion_diy_template` | DiyTemplateDO | 测试 DDL + Entity | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 可空性放宽 2 列；待确认 1 列 |
| Mall-Promotion | `promotion_kefu_conversation` | KeFuConversationDO | 仅 Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_kefu_message` | KeFuMessageDO | 仅 Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | promotion_kefu_conversation | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_point_activity` | PointActivityDO | 仅 Entity | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_point_product` | PointProductDO | 仅 Entity | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | promotion_point_activity | 无任何 DDL 依据 |
| Mall-Promotion | `promotion_reward_activity` | RewardActivityDO | 测试 DDL + Entity | 16 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 测试 DDL 多出 product_spu_ids；Entity 多出 1 列；可空性放宽 6 列；待确认 1 列 |
| Mall-Promotion | `promotion_seckill_activity` | SeckillActivityDO | 测试 DDL + Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 测试 DDL 多出 order_count、total_price、user_count；可空性放宽 7 列；冲突备注 2 处；待确认 1 列 |
| Mall-Promotion | `promotion_seckill_config` | SeckillConfigDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 测试 DDL 多出 pic_url；Entity 多出 1 列；可空性放宽 4 列 |
| Mall-Promotion | `promotion_seckill_product` | SeckillProductDO | 仅 Entity | 16 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | promotion_seckill_activity、promotion_seckill_config | 无任何 DDL 依据；待确认 1 列；TypeHandler 未开启 autoResultMap |
| Mall-Statistics | `product_statistics` | ProductStatisticsDO | 仅 Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Statistics | `trade_statistics` | TradeStatisticsDO | 仅 Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Trade | `trade_after_sale` | AfterSaleDO | 测试 DDL + Entity | 35 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | LogisticsDO、member_user、pay_refund、product_sku、product_spu、system_users、trade_order、trade_order_item | 可空性放宽 14 列；冲突备注 4 处；待确认 5 列 |
| Mall-Trade | `trade_after_sale_log` | AfterSaleLogDO | 测试 DDL + Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user、system_users、trade_after_sale | 测试 DDL 多出 order_id、order_item_id；Entity 多出 1 列；可空性放宽 5 列 |
| Mall-Trade | `trade_brokerage_record` | BrokerageRecordDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.2) | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | member_user | 冲突备注 3 处 |
| Mall-Trade | `trade_brokerage_user` | BrokerageUserDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.2) | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | member_user | 测试 DDL 多出 price；Entity 多出 1 列；可空性放宽 1 列；冲突备注 2 处 |
| Mall-Trade | `trade_brokerage_withdraw` | BrokerageWithdrawDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.2) | 25 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user | 测试 DDL 多出 account_no、account_qr_code_url、name；Entity 多出 7 列；冲突备注 3 处 |
| Mall-Trade | `trade_cart` | CartDO | 仅 Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user、product_sku、product_spu | 无任何 DDL 依据 |
| Mall-Trade | `trade_config` | TradeConfigDO | 仅 Entity + 历史官方 DDL(v1.8.2) | 22 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 一致 |
| Mall-Trade | `trade_delivery_express` | DeliveryExpressDO | 测试 DDL + Entity | 12 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 可空性放宽 2 列 |
| Mall-Trade | `trade_delivery_express_template` | DeliveryExpressTemplateDO | 仅 Entity | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 无任何 DDL 依据 |
| Mall-Trade | `trade_delivery_express_template_charge` | DeliveryExpressTemplateChargeDO | 仅 Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | trade_delivery_express_template | 无任何 DDL 依据；待确认 1 列 |
| Mall-Trade | `trade_delivery_express_template_free` | DeliveryExpressTemplateFreeDO | 仅 Entity | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | trade_delivery_express_template | 无任何 DDL 依据；待确认 1 列 |
| Mall-Trade | `trade_delivery_pick_up_store` | DeliveryPickUpStoreDO | 仅 Entity | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 无任何 DDL 依据；待确认 1 列 |
| Mall-Trade | `trade_order` | TradeOrderDO | 测试 DDL + Entity | 59 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | member_user、pay_order、promotion_bargain_activity、promotion_bargain_record、promotion_combination_activity、promotion_combination_record、promotion_point_activity、promotion_seckill_activity、trade_brokerage_user、trade_delivery_express、trade_delivery_pick_up_store | 测试 DDL 多出 after_sale_status、delivery_template_id、give_coupons_map、order_price、receiver_post_code；可空性放宽 20 列；待确认 3 列 |
| Mall-Trade | `trade_order_item` | TradeOrderItemDO | 测试 DDL + Entity | 29 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user、product_sku、trade_after_sale、trade_cart、trade_order | 类型调整 1 列；可空性放宽 10 列 |
| Mall-Trade | `trade_order_log` | TradeOrderLogDO | 仅 Entity | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user、system_users、trade_order | 无任何 DDL 依据 |
| Member | `member_address` | MemberAddressDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 一致 |
| Member | `member_config` | MemberConfigDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 一致 |
| Member | `member_experience_record` | MemberExperienceRecordDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user | 一致 |
| Member | `member_group` | MemberGroupDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 10 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 类型调整 1 列 |
| Member | `member_level` | MemberLevelDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 类型调整 1 列 |
| Member | `member_level_record` | MemberLevelRecordDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 15 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_level、member_user | 一致 |
| Member | `member_point_record` | MemberPointRecordDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | member_user | 类型调整 1 列 |
| Member | `member_sign_in_config` | MemberSignInConfigDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 一致 |
| Member | `member_sign_in_record` | MemberSignInRecordDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 一致 |
| Member | `member_tag` | MemberTagDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 8 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | — | 一致 |
| Member | `member_user` | MemberUserDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 28 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | member_group、member_level | 类型调整 4 列 |
| Pay | `pay_app` | PayAppDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | Entity 多出 1 列；类型调整 1 列；可空性放宽 2 列 |
| Pay | `pay_channel` | PayChannelDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | pay_app | 类型调整 1 列 |
| Pay | `pay_demo_order` | PayDemoOrderDO | 仅 Entity + 历史官方 DDL(v1.7.3) | 18 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | pay_order | 一致 |
| Pay | `pay_demo_withdraw` | PayDemoWithdrawDO | 仅 Entity | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 仅主键 | pay_transfer | 无任何 DDL 依据 |
| Pay | `pay_notify_log` | PayNotifyLogDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | pay_notify_task | 类型调整 1 列 |
| Pay | `pay_notify_task` | PayNotifyTaskDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 19 | `id` BIGINT 自增 | 有，`tenant_id`（继承 TenantBaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | pay_app、pay_order、pay_refund、pay_transfer | Entity 多出 2 列；类型调整 2 列 |
| Pay | `pay_order` | PayOrderDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 28 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | pay_app、pay_channel、pay_order_extension | 测试 DDL 多出 notify_time；类型调整 5 列；可空性放宽 2 列 |
| Pay | `pay_order_extension` | PayOrderExtensionDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 17 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | pay_channel、pay_order | 类型调整 1 列 |
| Pay | `pay_refund` | PayRefundDO | 测试 DDL + Entity + 历史官方 DDL(v1.7.3) | 29 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | pay_app、pay_channel、pay_order | 类型调整 4 列；可空性放宽 5 列 |
| Pay | `pay_transfer` | PayTransferDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.3) | 28 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 2 个二级索引 | pay_app、pay_channel | 类型调整 3 列；可空性放宽 5 列 |
| Pay | `pay_wallet` | PayWalletDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.1) | 13 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | member_user、system_users | 类型调整 1 列 |
| Pay | `pay_wallet_recharge` | PayWalletRechargeDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 22 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | pay_order、pay_refund、pay_wallet | 一致 |
| Pay | `pay_wallet_recharge_package` | PayWalletRechargePackageDO | 仅 Entity + 历史官方 DDL(v1.8.3) | 11 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 1 个二级索引 | — | 一致 |
| Pay | `pay_wallet_transaction` | PayWalletTransactionDO | 测试 DDL + Entity + 历史官方 DDL(v1.8.1) | 14 | `id` BIGINT 自增 | 有，`tenant_id`（继承 BaseDO） | 有，BaseDO 5 列 | 有，`deleted` BIT(1) | 主键 + 3 个二级索引 | pay_wallet | 类型调整 1 列；可空性放宽 2 列 |

## 3. 字段说明

- **数据来源**：「测试 DDL」指模块 `src/test/resources/sql/create_tables.sql`（H2 方言，已转换为 MySQL）；「历史官方 DDL」指上游旧 tag 的 MySQL 建表语句，版本不匹配，只作参照；「仅 Entity」表示没有任何 SQL 依据，列类型按第 4 节的规则推断，长度无依据的列已标记待确认。
- **租户字段**：继承 `TenantBaseDO` 的 14 张表带 `tenantId`；其余 122 张表的 DO 只继承 `BaseDO`，但 `TenantDatabaseInterceptor` 按表名追加租户条件，六个模块没有 `@TenantIgnore` 实体，所以同样需要 `tenant_id` 列。平台级的菜单、字典在基线里，不属于本清单。
- **审计字段 / 逻辑删除**：全部表沿用 `BaseDO`（`creator`、`create_time`、`updater`、`update_time`、`deleted`）。
- **关联表**：从实体字段的 javadoc `{@link XxxDO}` 解析出的逻辑引用，数据库不建外键；括号里解析不到对应表的 DO 原样列出。完整关系见 [table-dependencies.md](table-dependencies.md)。
- **完整性**取值：`一致` 表示 Entity、测试 DDL、生成的 MySQL DDL 三者列集合一致；其余为差异提示，明细见 [schema-diff-report.md](schema-diff-report.md)。
