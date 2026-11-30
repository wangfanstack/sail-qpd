# 结构差异报告（schema-diff-report）

> 由 `python tools/sql-generator/sqltool.py gen-docs` 生成，请勿手工修改。

## 1. 概览

- Entity 与测试 DDL 都有、且列集合完全一致的表：65 张；测试 DDL 多出列的表：13 张。
- 只有 Entity、没有任何 DDL 依据的表：58 张（AI 28、Mall 21、Member 5、Pay 4）。
- 待确认列：33 个（第 4 节）。
- 历史官方 DDL 与当前 Entity 的列差异：见第 3 节。

## 2. Entity 与测试 DDL 的差异（逐表）

| 表 | 测试 DDL 多出的列（未建） | Entity 新增、测试 DDL 没有的列 | 类型调整 | 可空性放宽 | 类型 / 长度冲突 |
|---|---|---|---|---|---|
| `ai_ppt` | — | — | 测试DDL为 tinyint，统一为 INT（source、mode、status）；测试DDL varchar(65535) 超出 MySQL 上限，取 MEDIUMTEXT（content、slides） | user_id、source、mode、page_count、chat_model_id、image_model_id、status | — |
| `ai_request_log` | — | — | 测试DDL为 tinyint，统一为 INT（biz_type、status）；测试DDL varchar(65535) 超出 MySQL 上限，取 MEDIUMTEXT（response_metadata） | request_id、biz_type、status | — |
| `ai_skill` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name | — |
| `ai_skill_file` | — | — | 测试DDL为 tinyint，统一为 INT（type） | skill_id、name、type | — |
| `ai_speech` | — | — | 测试DDL varchar(65535) 超出 MySQL 上限，取 MEDIUMTEXT（input_text）；测试DDL为 tinyint，统一为 INT（status） | user_id、model_id、platform、model、api_key_id、input_text、voice、format、status | — |
| `ai_write` | — | — | 测试DDL varchar(65535) 超出 MySQL 上限，取 MEDIUMTEXT（prompt、generated_content、original_content）；测试DDL为 tinyint，统一为 INT（length、format、tone、language） | user_id、platform、model_id、model、prompt | — |
| `ai1_agent` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name | — |
| `ai1_knowledge_base` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name | — |
| `ai1_knowledge_document` | — | — | 测试DDL为 tinyint，统一为 INT（status） | knowledge_base_id、name | — |
| `ai1_mcp` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name、transport | — |
| `ai1_memory` | — | — | — | agent_id、user_id、content | — |
| `ai1_model` | — | — | 测试DDL为 tinyint，统一为 INT（type、status） | provider_id、name、model | — |
| `ai1_provider` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name、base_url | — |
| `ai1_session` | — | — | — | agent_id、user_id | — |
| `ai1_session_message` | — | — | 测试DDL为 tinyint，统一为 INT（status） | session_id、role、content | — |
| `ai1_skill` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name | — |
| `ai1_skill_file` | — | — | 测试DDL为 tinyint，统一为 INT（type） | skill_id、name | — |
| `im_channel` | — | — | 测试DDL为 tinyint，统一为 INT（status） | code、name | — |
| `im_channel_material` | — | — | 测试DDL为 tinyint，统一为 INT（type） | channel_id、type、title | — |
| `im_channel_message` | — | — | — | channel_id、material_id、type、send_time | — |
| `im_conversation_read` | — | — | 测试DDL为 tinyint，统一为 INT（conversation_type） | user_id、conversation_type、target_id、message_id、read_time | — |
| `im_face_pack` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name、status | — |
| `im_face_pack_item` | — | — | 测试DDL为 tinyint，统一为 INT（status） | pack_id、url、status | — |
| `im_face_user_item` | — | — | — | user_id、url | — |
| `im_friend` | — | — | 测试DDL为 tinyint，统一为 INT（add_source、status） | user_id、friend_user_id、status | — |
| `im_friend_request` | — | — | 测试DDL为 tinyint，统一为 INT（add_source、handle_result） | from_user_id、to_user_id | — |
| `im_group` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name、owner_user_id、status | — |
| `im_group_member` | — | — | 测试DDL为 tinyint，统一为 INT（status、role、add_source） | group_id、user_id、status | — |
| `im_group_message` | — | — | 测试DDL为 tinyint，统一为 INT（status、receipt_status） | sender_id、group_id、type、status、send_time | — |
| `im_group_request` | — | — | 测试DDL为 tinyint，统一为 INT（add_source、handle_result） | group_id、user_id | — |
| `im_private_message` | — | — | 测试DDL为 tinyint，统一为 INT（status、receipt_status） | sender_id、receiver_id、type、status、send_time | — |
| `im_rtc_call` | — | — | 测试DDL为 tinyint，统一为 INT（conversation_type、media_type、status、end_reason） | room、conversation_type、media_type、inviter_user_id、status、start_time | — |
| `im_rtc_participant` | — | — | 测试DDL为 tinyint，统一为 INT（role、status） | call_id、room、user_id、role、status、invite_time | — |
| `im_sensitive_word` | — | — | 测试DDL为 tinyint，统一为 INT（status） | word | — |
| `product_brand` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name、pic_url、status | — |
| `product_category` | big_pic_url | — | 测试DDL为 tinyint，统一为 INT（status） | parent_id、name、pic_url、status | — |
| `product_comment` | — | — | 测试DDL为 tinyint，统一为 INT（scores、description_scores、benefit_scores） | — | — |
| `product_property` | status | — | — | — | — |
| `product_property_value` | status | — | — | — | — |
| `product_sku` | sub_commission_first_price、sub_commission_second_price | second_brokerage_price、first_brokerage_price | — | spu_id、pic_url | — |
| `product_spu` | — | — | 测试DDL为 tinyint，统一为 INT（status） | name、keyword、introduction、description、category_id、pic_url、status、spec_type、market_price、delivery_types、delivery_template_id、give_integral、sub_commission_type | — |
| `promotion_article` | — | — | — | category_id、spu_id、title、pic_url、sort、status、recommend_hot、recommend_banner、content | 测试DDL类型 varchar 与 Entity 的 Integer 不一致，以 Entity 为准（browse_count） |
| `promotion_article_category` | — | — | — | name、status、sort | — |
| `promotion_combination_activity` | order_user_count、success_num、total_num | — | — | name、total_limit_count、single_limit_count、start_time、end_time、user_size、virtual_group、status、limit_duration | 测试DDL类型 varchar 与 Entity 的 LocalDateTime 不一致，以 Entity 为准（start_time、end_time） |
| `promotion_combination_record` | — | — | — | activity_id、combination_price、spu_id、spu_name、sku_id、count、user_id、head_id、status、order_id、user_size、user_count、virtual_group | — |
| `promotion_coupon` | — | — | — | template_id、name、status、user_id、take_type、use_price、valid_start_time、valid_end_time、product_scope、discount_type | — |
| `promotion_coupon_template` | — | — | — | name、status、total_count、take_limit_count、take_type、use_price、product_scope、validity_type、discount_type | — |
| `promotion_discount_activity` | — | — | — | name、status、start_time、end_time | — |
| `promotion_discount_product` | — | — | — | activity_id、spu_id、sku_id、discount_type、activity_name、activity_status、activity_start_time、activity_end_time | — |
| `promotion_diy_page` | — | — | — | name | — |
| `promotion_diy_template` | — | — | — | name、property | — |
| `promotion_reward_activity` | product_spu_ids | product_scope_values | — | name、status、start_time、end_time、condition_type、product_scope | — |
| `promotion_seckill_activity` | order_count、total_price、user_count | — | — | spu_id、name、status、start_time、end_time、sort、config_ids | 测试DDL类型 varchar 与 Entity 的 LocalDateTime 不一致，以 Entity 为准（start_time、end_time） |
| `promotion_seckill_config` | pic_url | slider_pic_urls | — | name、start_time、end_time、status | — |
| `trade_after_sale` | — | — | — | no、status、way、type、user_id、apply_reason、order_id、order_no、order_item_id、spu_id、spu_name、sku_id、count、refund_price | 测试DDL类型 varchar 与 Entity 的 LocalDateTime 不一致，以 Entity 为准（audit_time、refund_time、delivery_time、receive_time） |
| `trade_after_sale_log` | order_id、order_item_id | operate_type | — | user_id、user_type、after_sale_id、after_status、content | — |
| `trade_brokerage_record` | — | — | — | — | 测试DDL类型 varchar 与 Entity 的 Integer 不一致，以 Entity 为准（biz_type、status）；测试DDL类型 varchar 与 Entity 的 LocalDateTime 不一致，以 Entity 为准（unfreeze_time） |
| `trade_brokerage_user` | price | brokerage_price | — | bind_user_id | 测试DDL类型 varchar 与 Entity 的 LocalDateTime 不一致，以 Entity 为准（bind_user_time、brokerage_time） |
| `trade_brokerage_withdraw` | account_no、account_qr_code_url、name | pay_transfer_id、user_account、transfer_error_msg、transfer_channel_code、user_name、transfer_time、qr_code_url | — | — | 测试DDL类型 varchar 与 Entity 的 Integer 不一致，以 Entity 为准（type、status）；测试DDL类型 varchar 与 Entity 的 LocalDateTime 不一致，以 Entity 为准（audit_time） |
| `trade_delivery_express` | — | — | — | sort、status | — |
| `trade_order` | after_sale_status、delivery_template_id、give_coupons_map、order_price、receiver_post_code | — | — | no、type、terminal、user_id、user_ip、status、product_count、pay_status、discount_price、delivery_price、adjust_price、pay_price、delivery_type、receiver_name、receiver_mobile、receiver_area_id、receiver_detail_address、coupon_id、coupon_price、point_price | — |
| `trade_order_item` | — | — | 测试DDL为 int，按 Entity 放宽为 BIGINT（cart_id） | user_id、order_id、spu_id、spu_name、sku_id、count、price、discount_price、pay_price、after_sale_status | — |
| `member_group` | — | — | 测试DDL为 tinyint，统一为 INT（status） | — | — |
| `member_level` | — | — | 测试DDL为 tinyint，统一为 INT（status） | — | — |
| `member_point_record` | — | — | 测试DDL为 tinyint，统一为 INT（biz_type） | — | — |
| `member_user` | — | — | 测试DDL为 tinyint，统一为 INT（status、register_terminal、sex）；测试DDL为 bigint，统一为 INT（experience） | — | — |
| `pay_app` | — | transfer_notify_url | 测试DDL为 tinyint，统一为 INT（status） | app_key、order_notify_url | — |
| `pay_channel` | — | — | 测试DDL为 tinyint，统一为 INT（status） | — | — |
| `pay_notify_log` | — | — | 测试DDL为 tinyint，统一为 INT（status） | — | — |
| `pay_notify_task` | — | merchant_transfer_id、merchant_refund_id | 测试DDL为 tinyint，统一为 INT（type、status） | — | — |
| `pay_order` | notify_time | — | 测试DDL为 tinyint，统一为 INT（user_type、status）；测试DDL为 bigint，统一为 INT（price、channel_fee_price、refund_price） | price、refund_price | — |
| `pay_order_extension` | — | — | 测试DDL为 tinyint，统一为 INT（status） | — | — |
| `pay_refund` | — | — | 测试DDL为 tinyint，统一为 INT（user_type、status）；测试DDL为 bigint，统一为 INT（pay_price、refund_price） | no、order_no、merchant_refund_id、pay_price、refund_price | — |
| `pay_transfer` | — | — | 测试DDL为 tinyint，统一为 INT（user_type、status）；测试DDL为 bigint，统一为 INT（price） | no、channel_id、channel_code、merchant_transfer_id、user_account | — |
| `pay_wallet` | — | — | 测试DDL为 tinyint，统一为 INT（user_type） | — | — |
| `pay_wallet_transaction` | — | — | 测试DDL为 tinyint，统一为 INT（biz_type） | title、price | — |

说明：

- **测试 DDL 多出的列**：Entity 没有映射，当前代码不会读写，建表脚本不建这些列。
- **Entity 新增的列**：代码已经在读写，但测试 DDL 落后于 Entity；类型按第 4 节的证据链推断。
- **可空性放宽**：测试 DDL 为 NOT NULL 但没有默认值，而插入代码并不总是赋值；保持 NOT NULL 会让 INSERT 在严格模式下失败，所以放宽为可空。

## 3. 历史官方 DDL 与当前 Entity 的差异

| 表 | 历史版本 | 当前 Entity 新增的列 | 历史版本有、当前没有的列 | 类型变化（历史 → 现在） |
|---|---|---|---|---|
| `trade_brokerage_record` | v1.8.2 | source_user_id、source_user_level | — | — |
| `trade_brokerage_user` | v1.8.2 | brokerage_price | price | — |
| `trade_brokerage_withdraw` | v1.8.2 | pay_transfer_id、qr_code_url、transfer_channel_code、transfer_error_msg、transfer_time、user_account、user_name | account_no、account_qr_code_url、name | — |
| `trade_config` | v1.8.2 | after_sale_refund_reasons、after_sale_return_reasons、brokerage_poster_urls、brokerage_withdraw_fee_percent、brokerage_withdraw_types、delivery_express_free_enabled、delivery_express_free_price、delivery_pick_up_enabled | brokerage_bank_names、brokerage_post_urls、brokerage_withdraw_type | — |
| `member_address` | v1.8.3 | — | — | — |
| `member_config` | v1.8.3 | — | — | — |
| `member_experience_record` | v1.8.3 | — | — | — |
| `member_group` | v1.8.3 | — | — | — |
| `member_level` | v1.8.3 | — | — | — |
| `member_level_record` | v1.8.3 | — | — | — |
| `member_point_record` | v1.8.3 | — | — | — |
| `member_sign_in_config` | v1.8.3 | — | — | — |
| `member_sign_in_record` | v1.8.3 | experience | — | — |
| `member_tag` | v1.8.3 | — | — | — |
| `member_user` | v1.8.3 | email、introduction | — | — |
| `pay_app` | v1.7.3 | app_key、order_notify_url、transfer_notify_url | merchant_id、pay_notify_url | — |
| `pay_channel` | v1.7.3 | — | merchant_id | — |
| `pay_demo_order` | v1.7.3 | pay_status | payed | — |
| `pay_notify_log` | v1.7.3 | — | — | — |
| `pay_notify_task` | v1.7.3 | merchant_refund_id、merchant_transfer_id | merchant_id | — |
| `pay_order` | v1.7.3 | channel_fee_price、extension_id、no、price、refund_price、user_id、user_type | amount、channel_fee_amount、merchant_id、notify_status、notify_time、refund_amount、refund_status、refund_times、success_extension_id | — |
| `pay_order_extension` | v1.7.3 | channel_error_code、channel_error_msg | — | — |
| `pay_refund` | v1.7.3 | channel_notify_data、merchant_refund_id、no、order_no、pay_price、refund_price、user_id、user_type | channel_extras、expire_time、merchant_id、merchant_refund_no、notify_status、notify_time、pay_amount、refund_amount、trade_no、type | — |
| `pay_transfer` | v1.8.3 | channel_error_code、channel_error_msg、channel_extras、channel_notify_data、channel_package_info、channel_transfer_no、merchant_transfer_id、notify_url、user_account、user_id、user_ip、user_name、user_type | extension_id、merchant_order_id、payee_info、type | — |
| `pay_wallet` | v1.8.1 | freeze_price | — | — |
| `pay_wallet_recharge` | v1.8.3 | — | — | — |
| `pay_wallet_recharge_package` | v1.8.3 | — | — | — |
| `pay_wallet_transaction` | v1.8.1 | price、title | amount、description、transaction_time | — |

历史版本来自上游旧 tag，版本不匹配，只说明「代码相对旧版多了什么」，不代表当前结构有误。

## 4. 待确认清单（33 列）

这些列没有测试 DDL，也没有请求对象的长度约束，长度是默认值，需要项目负责人确认后调整 `tools/sql-generator/spec/ddl.json` 再重新生成。

| 列 | 当前类型 | 依据 | 说明 |
|---|---|---|---|
| `ai_asr.file_name` | VARCHAR(255) | 取自文件 URL 的文件名部分（AiAsrServiceImpl） | 按常见文件名上限估算 |
| `ai_chat_conversation.system_message` | MEDIUMTEXT | 系统提示词，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_chat_message.reasoning_content` | MEDIUMTEXT | 模型推理过程文本，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_chat_message.segment_ids` | VARCHAR(1000) | 知识库段落编号列表（LongListTypeHandler 逗号拼接） | 按 50 个 19 位编号估算 |
| `ai_chat_role.category` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `ai_chat_role.system_message` | MEDIUMTEXT | 系统提示词，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_chat_role.mcp_client_names` | VARCHAR(1000) | MCP client 名称列表（StringListTypeHandler） | 按名称列表估算 |
| `ai_drama_script.source_material` | MEDIUMTEXT | 创作资料原文，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_drama_script.worldbuilding` | MEDIUMTEXT | 世界观设定文本，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_drama_storyboard.source_text` | MEDIUMTEXT | 剧本片段原文，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_drama_storyboard.scene_text` | MEDIUMTEXT | 画面描述文本，请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `ai_ocr.file_name` | VARCHAR(255) | 取自文件 URL 的文件名部分（AiOcrServiceImpl） | 按常见文件名上限估算 |
| `ai_workflow.graph` | MEDIUMTEXT | 工作流模型 JSON 文本（String 字段），请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `promotion_article.author` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `promotion_banner.memo` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `promotion_coupon.product_scope_values` | TEXT | 商品范围 SPU 编号列表（LongListTypeHandler） | 指定商品时编号可能较多，按 TEXT 估算 |
| `promotion_coupon_template.product_scope_values` | TEXT | 商品范围 SPU 编号列表（LongListTypeHandler） | 指定商品时编号可能较多，按 TEXT 估算 |
| `promotion_diy_page.property` | MEDIUMTEXT | JSON 格式的页面属性（String 字段），请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `promotion_diy_template.property` | MEDIUMTEXT | JSON 格式的模板属性（String 字段），请求对象未限制长度 | 长文本，按 MEDIUMTEXT 估算 |
| `promotion_reward_activity.product_scope_values` | TEXT | 商品范围 SPU 编号列表（LongListTypeHandler） | 指定商品时编号可能较多，按 TEXT 估算 |
| `promotion_seckill_activity.config_ids` | VARCHAR(1000) | 秒杀时段编号列表（LongListTypeHandler） | 按时段数量估算 |
| `promotion_seckill_product.config_ids` | VARCHAR(1000) | 冗余自 promotion_seckill_activity.config_ids | 按时段数量估算 |
| `trade_after_sale.apply_reason` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_after_sale.apply_description` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_after_sale.audit_reason` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_after_sale.logistics_no` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_after_sale.receive_reason` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_delivery_express_template_charge.area_ids` | TEXT | 配送区域编号列表（IntegerListTypeHandler） | 全国约 3000 个行政区，按 TEXT 估算 |
| `trade_delivery_express_template_free.area_ids` | TEXT | 配送区域编号列表（IntegerListTypeHandler） | 全国约 3000 个行政区，按 TEXT 估算 |
| `trade_delivery_pick_up_store.verify_user_ids` | VARCHAR(1000) | 管理员编号列表（LongListTypeHandler） | 按店员数量估算 |
| `trade_order.user_remark` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_order.logistics_no` | VARCHAR(255) | 默认值 | 长度无依据，默认 VARCHAR(255) |
| `trade_order.give_coupon_ids` | VARCHAR(1000) | 赠送的优惠劵编号列表（LongListTypeHandler） | 按赠送数量估算 |

## 5. 二级索引清单

| 表 | 类型 | 索引名 | 列 | 依据 |
|---|---|---|---|---|
| `ai_api_key` | 普通 | `idx_platform_status` | `tenant_id`, `platform`, `status` | 查询：AiApiKeyMapper.selectFirstByPlatformAndStatus |
| `ai_asr` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiAsrMapper.selectPageByUserId |
| `ai_chat_conversation` | 普通 | `idx_user_id_pinned` | `tenant_id`, `user_id`, `pinned` | 查询：AiChatConversationMapper.selectListByUserIdAndPinned |
| `ai_chat_message` | 普通 | `idx_conversation_id` | `tenant_id`, `conversation_id` | 查询：AiChatMessageMapper.selectListByConversationId |
| `ai_chat_message` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiChatMessageMapper.selectPage(user_id) |
| `ai_chat_role` | 普通 | `idx_category` | `tenant_id`, `category` | 查询：AiChatRoleMapper.selectPage(category) |
| `ai_drama_audio` | 普通 | `idx_project_id_type` | `tenant_id`, `project_id`, `type` | 查询：AiDramaAudioMapper.selectListByProjectIdAndType |
| `ai_drama_audio` | 普通 | `idx_character_id` | `tenant_id`, `character_id` | 查询：AiDramaAudioMapper.deleteByCharacterId |
| `ai_drama_canvas` | 唯一 | `uk_project_id` | `project_id` | 源码约束：AiDramaCanvasServiceImpl.saveCanvasMy 依赖唯一键冲突（DuplicateKeyException）防止并发首存 |
| `ai_drama_character` | 普通 | `idx_project_id` | `tenant_id`, `project_id` | 查询：AiDramaCharacterMapper.selectListByProjectId |
| `ai_drama_character_appearance` | 普通 | `idx_character_id` | `tenant_id`, `character_id` | 查询：AiDramaCharacterAppearanceMapper.selectListByCharacterId |
| `ai_drama_character_appearance` | 普通 | `idx_status_update_time` | `tenant_id`, `status`, `update_time` | 查询：AiDramaCharacterAppearanceMapper.selectListByStatusAndUpdateTimeLt |
| `ai_drama_director` | 唯一 | `uk_project_id_node_id` | `project_id`, `node_id` | 源码约束：AiDramaCanvasServiceImpl.saveDirectorMy 依赖唯一键冲突（DuplicateKeyException）防止并发首存 |
| `ai_drama_location` | 普通 | `idx_project_id` | `tenant_id`, `project_id` | 查询：AiDramaLocationMapper.selectListByProjectId |
| `ai_drama_location` | 普通 | `idx_status_update_time` | `tenant_id`, `status`, `update_time` | 查询：AiDramaLocationMapper.selectListByStatusAndUpdateTimeLt |
| `ai_drama_motion_reference` | 普通 | `idx_project_id` | `tenant_id`, `project_id` | 查询：AiDramaMotionReferenceMapper.selectListByProjectId |
| `ai_drama_project` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiDramaProjectMapper.selectPageByUserId |
| `ai_drama_project` | 普通 | `idx_public_status_compose_status` | `tenant_id`, `public_status`, `compose_status` | 查询：AiDramaProjectMapper.selectPageByPublic |
| `ai_drama_project` | 普通 | `idx_compose_status_update_time` | `tenant_id`, `compose_status`, `update_time` | 查询：AiDramaProjectMapper.selectListByComposeStatusAndUpdateTimeLt |
| `ai_drama_script` | 普通 | `idx_project_id` | `tenant_id`, `project_id` | 查询：AiDramaScriptMapper.selectListByProjectId |
| `ai_drama_storyboard` | 普通 | `idx_project_id_script_id` | `tenant_id`, `project_id`, `script_id` | 查询：AiDramaStoryboardMapper.selectListByProjectId / deleteByProjectIdAndScriptId |
| `ai_drama_storyboard` | 普通 | `idx_video_status_update_time` | `tenant_id`, `video_status`, `update_time` | 查询：AiDramaStoryboardMapper.selectListByVideoStatusAndUpdateTimeLt |
| `ai_drama_video_submission` | 普通 | `idx_storyboard_id_task_id` | `tenant_id`, `storyboard_id`, `task_id` | 查询：AiDramaVideoSubmissionMapper.selectListByStoryboardId / selectByStoryboardIdAndTaskId |
| `ai_drama_video_submission` | 普通 | `idx_request_id` | `tenant_id`, `request_id` | 查询：AiDramaVideoSubmissionMapper.selectByRequestId |
| `ai_drama_video_submission` | 普通 | `idx_project_id` | `tenant_id`, `project_id` | 查询：AiDramaVideoSubmissionMapper.deleteByProjectId |
| `ai_drama_visual_asset` | 普通 | `idx_project_id_kind_parent_id` | `tenant_id`, `project_id`, `kind`, `parent_id` | 查询：AiDramaVisualAssetMapper.selectListByProjectIdAndKindAndParentIdIsNull |
| `ai_drama_visual_asset` | 普通 | `idx_storyboard_id_kind_parent_id` | `tenant_id`, `storyboard_id`, `kind`, `parent_id` | 查询：AiDramaVisualAssetMapper.selectByStoryboardIdAndKindAndParentIdIsNull |
| `ai_drama_visual_asset` | 普通 | `idx_parent_id` | `tenant_id`, `parent_id` | 查询：AiDramaVisualAssetMapper.selectListByParentId |
| `ai_drama_visual_asset` | 普通 | `idx_status_update_time` | `tenant_id`, `status`, `update_time` | 查询：AiDramaVisualAssetMapper.selectListByStatusAndUpdateTimeLt |
| `ai_image` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiImageMapper.selectPageByUserId |
| `ai_image` | 普通 | `idx_public_status_status` | `tenant_id`, `public_status`, `status` | 查询：AiImageMapper.selectPageByPublic |
| `ai_image` | 普通 | `idx_task_id` | `tenant_id`, `task_id` | 查询：AiImageMapper.selectListByTaskId |
| `ai_image` | 普通 | `idx_parent_id` | `tenant_id`, `parent_id` | 查询：AiImageMapper.selectListByParentId |
| `ai_image` | 普通 | `idx_status_create_time` | `tenant_id`, `status`, `create_time` | 查询：AiImageMapper.selectListByStatusAndCreateTimeLt |
| `ai_knowledge_document` | 普通 | `idx_knowledge_id` | `tenant_id`, `knowledge_id` | 查询：AiKnowledgeDocumentMapper.selectPage(knowledge_id) |
| `ai_knowledge_segment` | 普通 | `idx_document_id` | `tenant_id`, `document_id` | 查询：AiKnowledgeSegmentMapper.selectListByDocumentId |
| `ai_knowledge_segment` | 普通 | `idx_knowledge_id_status` | `tenant_id`, `knowledge_id`, `status` | 查询：AiKnowledgeSegmentMapper.selectListByKnowledgeIdAndStatus |
| `ai_knowledge_segment` | 普通 | `idx_vector_id` | `tenant_id`, `vector_id` | 查询：AiKnowledgeSegmentMapper.selectListByVectorIds |
| `ai_mind_map` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiMindMapMapper.selectPage(user_id) |
| `ai_model` | 普通 | `idx_status_type` | `tenant_id`, `status`, `type` | 查询：AiChatMapper.selectListByStatusAndType |
| `ai_music` | 唯一 | `uk_api_key_id_task_id_clip_id` | `api_key_id`, `task_id`, `clip_id` | 源码约束：AiMusicServiceImpl.splitMusic 注释“插入撞唯一键 (api_key_id, task_id, clip_id) 时抛出异常整体回滚” |
| `ai_music` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiMusicMapper.selectPageByUserId |
| `ai_music` | 普通 | `idx_status_create_time` | `tenant_id`, `status`, `create_time` | 查询：AiMusicMapper.selectListByStatusAndCreateTimeLt |
| `ai_ocr` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiOcrMapper.selectPageByUserId |
| `ai_ppt` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiPptMapper.selectPageByUserId |
| `ai_ppt` | 普通 | `idx_status_update_time` | `tenant_id`, `status`, `update_time` | 查询：AiPptMapper.selectListByStatusAndUpdateTimeLt |
| `ai_request_log` | 普通 | `idx_request_id` | `tenant_id`, `request_id` | 查询：AiRequestLogMapper.selectPage(request_id)；DO 注释声明 request_id 唯一 |
| `ai_request_log` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiRequestLogMapper.selectPage(user_id) |
| `ai_skill` | 普通 | `idx_name` | `tenant_id`, `name` | 查询：AiSkillMapper.selectByName（技能名租户内唯一，由应用层校验） |
| `ai_skill_file` | 普通 | `idx_skill_id_parent_id_name` | `tenant_id`, `skill_id`, `parent_id`, `name` | 查询：AiSkillFileMapper.selectBySkillIdAndParentIdAndName |
| `ai_speech` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：AiSpeechMapper.selectPageByUserId |
| `ai_speech` | 普通 | `idx_status_task_id` | `tenant_id`, `status`, `task_id` | 查询：AiSpeechMapper.selectListByStatusAndTaskIdNotNull |
| `ai_video` | 普通 | `idx_user_id_type` | `tenant_id`, `user_id`, `type` | 查询：AiVideoMapper.selectPageByUserId |
| `ai_video` | 普通 | `idx_public_status_status` | `tenant_id`, `public_status`, `status` | 查询：AiVideoMapper.selectPageByPublic |
| `ai_video` | 普通 | `idx_status_create_time` | `tenant_id`, `status`, `create_time` | 查询：AiVideoMapper.selectListByStatusAndCreateTimeLt |
| `ai_workflow` | 普通 | `idx_code` | `tenant_id`, `code` | 查询：AiWorkflowMapper.selectByCode |
| `ai1_knowledge_document` | 普通 | `idx_knowledge_base_id` | `tenant_id`, `knowledge_base_id` | 查询：Ai1KnowledgeDocumentMapper.selectListByKnowledgeBaseId |
| `ai1_memory` | 普通 | `idx_agent_id_user_id` | `tenant_id`, `agent_id`, `user_id` | 查询：Ai1MemoryMapper.selectByAgentIdAndUserId |
| `ai1_model` | 普通 | `idx_provider_id_model` | `tenant_id`, `provider_id`, `model` | 查询：Ai1ModelMapper.selectByProviderIdAndModel |
| `ai1_model` | 普通 | `idx_provider_id_type_status` | `tenant_id`, `provider_id`, `type`, `status` | 查询：Ai1ModelMapper.selectListByProviderIdAndTypeAndStatus |
| `ai1_session` | 普通 | `idx_agent_id_user_id` | `tenant_id`, `agent_id`, `user_id` | 查询：Ai1SessionMapper.selectListByAgentIdAndUserId |
| `ai1_session_message` | 普通 | `idx_session_id_status` | `tenant_id`, `session_id`, `status` | 查询：Ai1SessionMessageMapper.selectListBySessionId / selectIdListBySessionIdAndRoleAndStatus |
| `ai1_skill` | 普通 | `idx_name` | `tenant_id`, `name` | 查询：Ai1SkillMapper.selectByName（技能名租户内唯一，由应用层校验） |
| `ai1_skill_file` | 普通 | `idx_skill_id_parent_id_name` | `tenant_id`, `skill_id`, `parent_id`, `name` | 查询：Ai1SkillFileMapper.selectBySkillIdAndParentIdAndName |
| `im_channel` | 普通 | `idx_code` | `tenant_id`, `code` | 查询：ImChannelMapper.selectByCode（频道业务码唯一，由应用层校验） |
| `im_channel_material` | 普通 | `idx_channel_id` | `tenant_id`, `channel_id` | 查询：ImChannelMaterialMapper.selectListByChannelId |
| `im_channel_message` | 普通 | `idx_channel_id_send_time` | `tenant_id`, `channel_id`, `send_time` | 查询：ImChannelMessageMapper.selectPage(channel_id, send_time) |
| `im_conversation_read` | 唯一 | `uk_im_conversation_read_user_target` | `user_id`, `conversation_type`, `target_id`, `tenant_id` | 测试DDL唯一约束；ImConversationReadServiceImpl 捕获 DuplicateKeyException |
| `im_conversation_read` | 普通 | `idx_conversation_type_target_id` | `tenant_id`, `conversation_type`, `target_id` | 查询：ImConversationReadMapper.selectListByConversation |
| `im_face_pack_item` | 普通 | `idx_pack_id_status` | `tenant_id`, `pack_id`, `status` | 查询：ImFacePackItemMapper.selectListByPackIdsAndStatus |
| `im_face_user_item` | 唯一 | `uk_im_face_user_item_user_url_deleted` | `user_id`, `url`, `deleted` | 测试DDL唯一约束；ImFaceUserItemServiceImpl 捕获 DuplicateKeyException |
| `im_friend` | 唯一 | `uk_user_friend` | `user_id`, `friend_user_id`, `tenant_id` | 测试DDL唯一约束 |
| `im_friend` | 普通 | `idx_friend_user_id_status` | `tenant_id`, `friend_user_id`, `status` | 查询：ImFriendMapper.selectListByUserIdsAndFriendUserIdAndStatus |
| `im_friend_request` | 唯一 | `uk_im_friend_request` | `from_user_id`, `to_user_id`, `tenant_id` | 测试DDL唯一约束；ImFriendRequestServiceImpl 捕获 DuplicateKeyException |
| `im_friend_request` | 普通 | `idx_to_user_id` | `tenant_id`, `to_user_id` | 查询：ImFriendRequestMapper.selectMyList（from_user_id 或 to_user_id） |
| `im_group_member` | 唯一 | `uk_im_group_member` | `group_id`, `user_id`, `tenant_id` | 测试DDL唯一约束；ImGroupMemberServiceImpl 捕获 DuplicateKeyException |
| `im_group_member` | 普通 | `idx_user_id_status` | `tenant_id`, `user_id`, `status` | 查询：ImGroupMemberMapper.selectListByUserIdAndStatus |
| `im_group_message` | 唯一 | `uk_im_group_message_sender_client` | `sender_id`, `client_message_id`, `tenant_id` | 测试DDL唯一约束；ImGroupMessageServiceImpl 捕获 DuplicateKeyException（客户端消息幂等） |
| `im_group_message` | 普通 | `idx_group_id_id` | `tenant_id`, `group_id`, `id` | 查询：ImGroupMessageMapper.selectHistoryListByUser |
| `im_group_request` | 唯一 | `uk_im_group_request` | `group_id`, `user_id`, `tenant_id` | 测试DDL唯一约束；ImGroupRequestServiceImpl 捕获 DuplicateKeyException |
| `im_private_message` | 唯一 | `uk_im_private_message_sender_client` | `sender_id`, `client_message_id`, `tenant_id` | 测试DDL唯一约束；ImPrivateMessageServiceImpl 捕获 DuplicateKeyException（客户端消息幂等） |
| `im_private_message` | 普通 | `idx_sender_id_receiver_id_id` | `tenant_id`, `sender_id`, `receiver_id`, `id` | 查询：ImPrivateMessageMapper.selectHistoryList / updateBySenderIdAndReceiverIdAndIdLeAndReceiptStatus |
| `im_rtc_call` | 普通 | `idx_room` | `tenant_id`, `room` | 查询：ImRtcCallMapper.selectByRoom（room 由代码生成 UUID，DO 注释声明唯一） |
| `im_rtc_call` | 普通 | `idx_group_id_status` | `tenant_id`, `group_id`, `status` | 查询：ImRtcCallMapper.selectLastOneByGroupIdAndStatusIn |
| `im_rtc_call` | 普通 | `idx_status_start_time` | `tenant_id`, `status`, `start_time` | 查询：ImRtcCallMapper.selectListByStatusInAndStartTimeBefore |
| `im_rtc_participant` | 唯一 | `uk_im_rtc_participant_room_user` | `room`, `user_id`, `tenant_id` | 测试DDL唯一约束；ImRtcCallServiceImpl.joinParticipant 捕获 DuplicateKeyException |
| `im_rtc_participant` | 普通 | `idx_user_id_status` | `tenant_id`, `user_id`, `status` | 查询：ImRtcParticipantMapper.selectLastOneByUserIdAndStatus |
| `im_rtc_participant` | 普通 | `idx_status_invite_time` | `tenant_id`, `status`, `invite_time` | 查询：ImRtcParticipantMapper.selectListByStatusAndInviteTimeBefore |
| `im_rtc_participant` | 普通 | `idx_call_id` | `tenant_id`, `call_id` | 查询：ImRtcParticipantMapper.selectListByCallId |
| `im_sensitive_word` | 唯一 | `uk_im_sensitive_word` | `word`, `tenant_id` | 测试DDL唯一约束；ImSensitiveWordMapper.selectByWord |
| `product_browse_history` | 普通 | `idx_user_id_spu_id` | `tenant_id`, `user_id`, `spu_id` | 查询：ProductBrowseHistoryMapper.selectByUserIdAndSpuId |
| `product_category` | 普通 | `idx_parent_id` | `tenant_id`, `parent_id` | 查询：ProductCategoryMapper.selectList(parent_id) / selectCountByParentId |
| `product_comment` | 普通 | `idx_user_id_order_item_id` | `tenant_id`, `user_id`, `order_item_id` | 查询：ProductCommentMapper.selectByUserIdAndOrderItemId |
| `product_comment` | 普通 | `idx_spu_id_visible` | `tenant_id`, `spu_id`, `visible` | 查询：ProductCommentMapper.selectPage(spu_id, visible) |
| `product_favorite` | 普通 | `idx_user_id_spu_id` | `tenant_id`, `user_id`, `spu_id` | 查询：ProductFavoriteMapper.selectByUserIdAndSpuId |
| `product_property_value` | 普通 | `idx_property_id` | `tenant_id`, `property_id` | 查询：ProductPropertyValueMapper.selectListByPropertyId / selectByName |
| `product_sku` | 普通 | `idx_spu_id` | `tenant_id`, `spu_id` | 查询：ProductSkuMapper.selectListBySpuId |
| `product_spu` | 普通 | `idx_category_id` | `tenant_id`, `category_id` | 查询：ProductSpuMapper.selectPage(category_id) |
| `promotion_article` | 普通 | `idx_category_id` | `tenant_id`, `category_id` | 查询：ArticleMapper.selectPage(category_id) |
| `promotion_banner` | 普通 | `idx_position` | `tenant_id`, `position` | 查询：BannerMapper.selectBannerListByPosition |
| `promotion_bargain_activity` | 普通 | `idx_spu_id_status` | `tenant_id`, `spu_id`, `status` | 查询：BargainActivityMapper.selectBySpuIdAndStatusAndNow |
| `promotion_bargain_activity` | 普通 | `idx_status_start_time` | `tenant_id`, `status`, `start_time` | 查询：BargainActivityMapper.selectListByStatus |
| `promotion_bargain_help` | 普通 | `idx_record_id` | `tenant_id`, `record_id` | 查询：BargainHelpMapper.selectListByRecordId / selectCountByUserIdAndRecordId |
| `promotion_bargain_help` | 普通 | `idx_user_id_activity_id` | `tenant_id`, `user_id`, `activity_id` | 查询：BargainHelpMapper.selectCountByUserIdAndActivityId |
| `promotion_bargain_record` | 普通 | `idx_user_id_activity_id_status` | `tenant_id`, `user_id`, `activity_id`, `status` | 查询：BargainRecordMapper.selectListByUserIdAndActivityIdAndStatus |
| `promotion_bargain_record` | 普通 | `idx_activity_id_status` | `tenant_id`, `activity_id`, `status` | 查询：BargainRecordMapper.selectUserCountByActivityIdsAndStatus |
| `promotion_bargain_record` | 普通 | `idx_status` | `tenant_id`, `status` | 查询：BargainRecordMapper.selectListByStatusAndCount |
| `promotion_combination_activity` | 普通 | `idx_spu_id_status` | `tenant_id`, `spu_id`, `status` | 查询：CombinationActivityMapper.selectBySpuIdAndStatusAndNow |
| `promotion_combination_product` | 普通 | `idx_activity_id_spu_id_sku_id` | `tenant_id`, `activity_id`, `spu_id`, `sku_id` | 查询：CombinationProductMapper.selectPage(activity_id, spu_id, sku_id) |
| `promotion_combination_record` | 普通 | `idx_head_id_status_expire_time` | `tenant_id`, `head_id`, `status`, `expire_time` | 查询：CombinationRecordMapper.selectByHeadId / selectListByHeadIdAndStatusAndExpireTimeLt |
| `promotion_combination_record` | 普通 | `idx_user_id_activity_id` | `tenant_id`, `user_id`, `activity_id` | 查询：CombinationRecordMapper.selectByUserIdAndOrderId / selectListByUserIdAndActivityId |
| `promotion_combination_record` | 普通 | `idx_activity_id_status_head_id` | `tenant_id`, `activity_id`, `status`, `head_id` | 查询：CombinationRecordMapper.selectListByActivityIdAndStatusAndHeadId |
| `promotion_coupon` | 普通 | `idx_user_id_status` | `tenant_id`, `user_id`, `status` | 查询：CouponMapper.selectListByUserIdAndStatus |
| `promotion_coupon` | 普通 | `idx_template_id_user_id` | `tenant_id`, `template_id`, `user_id` | 查询：CouponMapper.selectListByTemplateIdAndUserId / selectCountByUserIdAndTemplateIdIn |
| `promotion_coupon` | 普通 | `idx_status_valid_end_time` | `tenant_id`, `status`, `valid_end_time` | 查询：CouponMapper.selectListByStatusAndValidEndTimeLe |
| `promotion_discount_product` | 普通 | `idx_sku_id_activity_status` | `tenant_id`, `sku_id`, `activity_status` | 查询：DiscountProductMapper.selectListBySkuIdsAndStatusAndNow |
| `promotion_discount_product` | 普通 | `idx_activity_id` | `tenant_id`, `activity_id` | 查询：DiscountProductMapper.selectListByActivityId |
| `promotion_diy_page` | 普通 | `idx_template_id` | `tenant_id`, `template_id` | 查询：DiyPageMapper.selectListByTemplateId |
| `promotion_kefu_conversation` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：KeFuConversationMapper.selectByUserId |
| `promotion_kefu_message` | 普通 | `idx_conversation_id_create_time` | `tenant_id`, `conversation_id`, `create_time` | 查询：KeFuMessageMapper.selectList / selectListByConversationIdAndUserTypeAndReadStatus |
| `promotion_point_product` | 普通 | `idx_activity_id_sku_id` | `tenant_id`, `activity_id`, `sku_id` | 查询：PointProductMapper.selectListByActivityIdAndSkuId |
| `promotion_seckill_activity` | 普通 | `idx_spu_id_status` | `tenant_id`, `spu_id`, `status` | 查询：SeckillActivityMapper.selectBySpuIdAndStatusAndNow |
| `promotion_seckill_product` | 普通 | `idx_activity_id_sku_id` | `tenant_id`, `activity_id`, `sku_id` | 查询：SeckillProductMapper.selectByActivityIdAndSkuId |
| `product_statistics` | 普通 | `idx_time_spu_id` | `tenant_id`, `time`, `spu_id` | 查询：ProductStatisticsMapper.selectListByTimeBetween / selectPageGroupBySpuId |
| `trade_statistics` | 普通 | `idx_time` | `tenant_id`, `time` | 查询：TradeStatisticsMapper.selectListByTimeBetween |
| `trade_after_sale` | 普通 | `idx_user_id_status` | `tenant_id`, `user_id`, `status` | 查询：AfterSaleMapper.selectPageByUserId / selectCountByUserIdAndStatus |
| `trade_after_sale_log` | 普通 | `idx_after_sale_id` | `tenant_id`, `after_sale_id` | 查询：AfterSaleLogMapper.selectListByAfterSaleId |
| `trade_brokerage_record` | 普通 | `idx_user_id_biz_type_status` | `tenant_id`, `user_id`, `biz_type`, `status` | 历史官方DDL(v1.8.2) idx_user_id；查询：BrokerageRecordMapper.selectCountAndSumPriceByUserIdInAndBizTypeAndStatus |
| `trade_brokerage_record` | 普通 | `idx_biz_type_biz_id` | `tenant_id`, `biz_type`, `biz_id` | 历史官方DDL(v1.8.2) idx_biz；查询：BrokerageRecordMapper.selectListByBizTypeAndBizId |
| `trade_brokerage_record` | 普通 | `idx_status_unfreeze_time` | `tenant_id`, `status`, `unfreeze_time` | 历史官方DDL(v1.8.2) idx_status；查询：BrokerageRecordMapper.selectListByStatusAndUnfreezeTimeLt |
| `trade_brokerage_user` | 普通 | `idx_bind_user_id` | `tenant_id`, `bind_user_id` | 历史官方DDL(v1.8.2) idx_invite_user_id；查询：BrokerageUserMapper.selectIdListByBindUserIdIn |
| `trade_brokerage_user` | 普通 | `idx_brokerage_enabled` | `tenant_id`, `brokerage_enabled` | 历史官方DDL(v1.8.2) idx_agent |
| `trade_brokerage_withdraw` | 普通 | `idx_user_id_status` | `tenant_id`, `user_id`, `status` | 历史官方DDL(v1.8.2) idx_user_id、idx_audit_status；查询：BrokerageWithdrawMapper.selectCountAndSumPriceByUserIdAndStatus |
| `trade_cart` | 普通 | `idx_user_id_sku_id` | `tenant_id`, `user_id`, `sku_id` | 查询：CartMapper.selectByUserIdAndSkuId / selectListByUserId |
| `trade_delivery_express` | 普通 | `idx_code` | `tenant_id`, `code` | 查询：DeliveryExpressMapper.selectByCode |
| `trade_delivery_express_template` | 普通 | `idx_name` | `tenant_id`, `name` | 查询：DeliveryExpressTemplateMapper.selectByName |
| `trade_delivery_express_template_charge` | 普通 | `idx_template_id` | `tenant_id`, `template_id` | 查询：DeliveryExpressTemplateChargeMapper.selectListByTemplateId |
| `trade_delivery_express_template_free` | 普通 | `idx_template_id` | `tenant_id`, `template_id` | 查询：DeliveryExpressTemplateFreeMapper.selectListByTemplateId |
| `trade_order` | 普通 | `idx_user_id_status` | `tenant_id`, `user_id`, `status` | 查询：TradeOrderMapper.selectPageCountByUserIdAndStatus / selectCountByUserIdAndStatus |
| `trade_order` | 普通 | `idx_pick_up_verify_code` | `tenant_id`, `pick_up_verify_code` | 查询：TradeOrderMapper.selectOneByPickUpVerifyCode |
| `trade_order` | 普通 | `idx_status_create_time` | `tenant_id`, `status`, `create_time` | 查询：TradeOrderMapper.selectListByStatusAndCreateTimeLt |
| `trade_order_item` | 普通 | `idx_order_id` | `tenant_id`, `order_id` | 查询：TradeOrderItemMapper.selectListByOrderId / selectListByOrderIdAndCommentStatus |
| `trade_order_log` | 普通 | `idx_order_id` | `tenant_id`, `order_id` | 查询：TradeOrderLogMapper.selectListByOrderId |
| `member_address` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 历史官方DDL(v1.8.3) idx_userId；查询：MemberAddressMapper.selectListByUserId |
| `member_experience_record` | 普通 | `idx_user_id_biz_type` | `tenant_id`, `user_id`, `biz_type` | 历史官方DDL(v1.8.3) idx_user_id、idx_user_biz_type |
| `member_level_record` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 历史官方DDL(v1.8.3) idx_user_id；查询：MemberLevelRecordMapper.selectPage(user_id) |
| `member_point_record` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 历史官方DDL(v1.8.3) index_userId；查询：MemberPointRecordMapper.selectPageByUserId |
| `member_point_record` | 普通 | `idx_title` | `tenant_id`, `title` | 历史官方DDL(v1.8.3) index_title |
| `member_sign_in_config` | 普通 | `idx_day` | `tenant_id`, `day` | 查询：MemberSignInConfigMapper.selectByDay |
| `member_sign_in_record` | 普通 | `idx_user_id` | `tenant_id`, `user_id` | 查询：MemberSignInRecordMapper.selectListByUserId |
| `member_user` | 普通 | `idx_mobile` | `tenant_id`, `mobile` | 查询：MemberUserMapper.selectByMobile；DO 注释提到 uk_mobile，是否唯一待确认 |
| `member_user` | 普通 | `idx_email` | `tenant_id`, `email` | 查询：MemberUserMapper.selectByEmail |
| `pay_app` | 普通 | `idx_app_key` | `tenant_id`, `app_key` | 查询：PayAppMapper.selectByAppKey |
| `pay_channel` | 普通 | `idx_app_id_code` | `tenant_id`, `app_id`, `code` | 查询：PayChannelMapper.selectByAppIdAndCode |
| `pay_notify_log` | 普通 | `idx_task_id` | `tenant_id`, `task_id` | 查询：PayNotifyLogMapper.selectListByTaskId |
| `pay_notify_task` | 普通 | `idx_status_next_notify_time` | `tenant_id`, `status`, `next_notify_time` | 查询：PayNotifyTaskMapper.selectListByNotify(status, next_notify_time) |
| `pay_order` | 普通 | `idx_app_id_merchant_order_id` | `tenant_id`, `app_id`, `merchant_order_id` | 查询：PayOrderMapper.selectByAppIdAndMerchantOrderId / selectCountByAppId |
| `pay_order` | 普通 | `idx_no` | `tenant_id`, `no` | 查询：PayOrderMapper.selectByNo |
| `pay_order` | 普通 | `idx_status_expire_time` | `tenant_id`, `status`, `expire_time` | 查询：PayOrderMapper.selectListByStatusAndExpireTimeLt |
| `pay_order_extension` | 普通 | `idx_no` | `tenant_id`, `no` | 查询：PayOrderExtensionMapper.selectByNo |
| `pay_order_extension` | 普通 | `idx_order_id_channel_id_status` | `tenant_id`, `order_id`, `channel_id`, `status` | 查询：PayOrderExtensionMapper.selectLastByOrderIdAndChannelIdAndStatus |
| `pay_order_extension` | 普通 | `idx_status_create_time` | `tenant_id`, `status`, `create_time` | 查询：PayOrderExtensionMapper.selectListByStatusAndCreateTimeGe |
| `pay_refund` | 普通 | `idx_app_id_merchant_refund_id` | `tenant_id`, `app_id`, `merchant_refund_id` | 查询：PayRefundMapper.selectByAppIdAndMerchantRefundId |
| `pay_refund` | 普通 | `idx_no` | `tenant_id`, `no` | 查询：PayRefundMapper.selectByNo / selectByAppIdAndNo |
| `pay_refund` | 普通 | `idx_app_id_order_id_status` | `tenant_id`, `app_id`, `order_id`, `status` | 查询：PayRefundMapper.selectCountByAppIdAndOrderId |
| `pay_transfer` | 普通 | `idx_no` | `tenant_id`, `no` | 查询：PayTransferMapper.selectByNo / selectByAppIdAndNo |
| `pay_transfer` | 普通 | `idx_app_id_merchant_transfer_id` | `tenant_id`, `app_id`, `merchant_transfer_id` | 查询：PayTransferMapper.selectByAppIdAndMerchantOrderId |
| `pay_wallet` | 普通 | `idx_user_id_user_type` | `tenant_id`, `user_id`, `user_type` | 查询：PayWalletMapper.selectByUserIdAndType |
| `pay_wallet_recharge` | 普通 | `idx_wallet_id_pay_status` | `tenant_id`, `wallet_id`, `pay_status` | 查询：PayWalletRechargeMapper.selectPage(wallet_id, pay_status) |
| `pay_wallet_recharge_package` | 普通 | `idx_name` | `tenant_id`, `name` | 查询：PayWalletRechargePackageMapper.selectByName |
| `pay_wallet_transaction` | 普通 | `idx_no` | `tenant_id`, `no` | 查询：PayWalletTransactionMapper.selectByNo |
| `pay_wallet_transaction` | 普通 | `idx_biz_type_biz_id` | `tenant_id`, `biz_type`, `biz_id` | 查询：PayWalletTransactionMapper.selectByBiz / selectByBizForUpdate |
| `pay_wallet_transaction` | 普通 | `idx_wallet_id_create_time` | `tenant_id`, `wallet_id`, `create_time` | 查询：PayWalletTransactionMapper.selectPage / selectPriceSum(wallet_id, create_time) |

没有二级索引的 26 张表（单行配置或按主键访问）：`ai_knowledge`、`ai_tool`、`ai_write`、`ai1_agent`、`ai1_knowledge_base`、`ai1_mcp`、`ai1_provider`、`im_face_pack`、`im_group`、`product_brand`、`product_property`、`promotion_article_category`、`promotion_coupon_template`、`promotion_discount_activity`、`promotion_diy_template`、`promotion_point_activity`、`promotion_reward_activity`、`promotion_seckill_config`、`trade_config`、`trade_delivery_pick_up_store`、`member_config`、`member_group`、`member_level`、`member_tag`、`pay_demo_order`、`pay_demo_withdraw`。

## 6. 评估后没有创建的约束

| 对象 | 原因 | 处理 |
|---|---|---|
| `member_user.uk_mobile` | 实体注释提到手机号唯一，但唯一键与逻辑删除冲突（删除后同一手机号无法再注册），代码里也只做查询校验 | 未创建；已建普通索引 `idx_mobile` |
| `ai_skill.name`、`ai1_skill.name` 唯一 | 名称唯一只由 Service 查询校验保证 | 未创建 |
| `ai_request_log.request_id` 唯一 | 请求编号由代码生成，没有唯一键依赖 | 未创建 |
| 外键 | 项目规范：不建外键，关联靠业务代码保证 | 未创建 |
| `trade_order` 按状态 + 时间的组合索引 | 列表按状态筛选并按创建时间排序时有潜在收益，但没有明确的慢查询证据 | 未创建，按需再加 |

## 7. 其它发现（只记录，未修改）

| 类别 | 内容 | 处理 |
|---|---|---|
| 文档与源码不一致 | `docs/modules/ai/pitfalls.md` §1.1 称「`TenantDatabaseInterceptor#computeIgnoreTable` 对未继承 `TenantBaseDO` 的实体自动跳过租户拼接」，与框架源码相反：只有带 `@TenantIgnore` 的实体才跳过（`docs/modules/im/pitfalls.md` §1.1 的说法才是对的）。六个模块没有 `@TenantIgnore` 实体，所以 122 张只继承 `BaseDO` 的表同样需要 `tenant_id` 列。 | 未修改文档；建表脚本按源码处理 |
| 模块文档表数量过期 | `docs/README.md` 的数据模型统计仍写作 pay 9 张、member 9 张等；当前代码实际是 pay 14、member 11、mall 49、ai 34、im 17、ai1 11 | 未修改；以 [table-inventory.md](table-inventory.md) 为准 |
| TypeHandler 未开启 autoResultMap | `promotion_seckill_product.config_ids` 用 `IntegerListTypeHandler`，但 `@TableName` 没有开启 `autoResultMap`，查询时该列不会经过 TypeHandler | 既有代码问题，未修改 |
| 映射关闭的字段 | `im_group_message.readCount` 标记 `exist = false`，没有对应的列；代码读取时由其它逻辑计算 | 未建列 |
| 仅存在于测试 SQL 的表 | mall 测试 DDL 的 `market_activity`、member 测试 DDL 的 `member_brokerage_record` 没有对应的 Entity，当前代码不会读写 | 未建表 |
| 默认值语义存疑 | `pay_order.success_time` 带 `DEFAULT CURRENT_TIMESTAMP`（测试 DDL 与历史官方 DDL 都如此），等待支付的订单该列也会有值 | 保留原默认值；代码不依赖它判空 |
| 基线自增起点落后于最大编号 | `system_menu` 的 `AUTO_INCREMENT = 25344` 小于最大编号 25378，`system_dict_data` 的 `AUTO_INCREMENT = 3020` 小于最大编号 3025；后台新建一条记录后自增会跳到最大编号之后，不会冲突 | 未修改基线；初始化数据使用 25400 起的固定编号 |
| 基线字典数据备注写反 | `trade_order_type` 中 value=2 的备注是「拼团订单」、value=3 的备注是「砍价订单」，与标签相反 | 未修改基线 |
| 接口在缺配置时空指针 | 没有任何启用的签到规则时，`MemberSignInRecordConvert.convert` 对空列表取最后一条会空指针；`trade_config` 没有数据行时，`BrokerageUserServiceImpl.getOrCreateBrokerageUser` 会空指针 | 未修改代码；初始化数据各放了一条占位配置规避，见 README |
| 交付物不在版本管理内 | `.gitignore` 忽略了 `script/**`、`docs/**`、`.claude/**`，本次生成的 SQL 和 `docs/database/` 默认不会进入 git | 未修改 `.gitignore`；需要入库时请自行调整 |
