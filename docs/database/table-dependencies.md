# 表依赖关系（table-dependencies）

> 由 `python tools/sql-generator/sqltool.py gen-docs` 生成，请勿手工修改。表之间不建外键，下面是代码层面的逻辑引用。

## 1. Maven 模块依赖

| 模块 | 依赖的项目模块 |
|---|---|
| AI（`yudao-module-ai`） | `yudao-module-infra`、`yudao-module-system` |
| AI1-SpringAI（`yudao-module-ai1-springai`） | `yudao-module-infra`、`yudao-module-system` |
| IM（`yudao-module-im`） | `yudao-module-infra`、`yudao-module-system` |
| Member（`yudao-module-member`） | `yudao-module-infra`、`yudao-module-system` |
| Pay（`yudao-module-pay`） | `yudao-module-system` |
| Mall-Product（`yudao-module-mall/yudao-module-product`） | `yudao-module-member`、`yudao-module-trade-api` |
| Mall-Promotion（`yudao-module-mall/yudao-module-promotion`） | `yudao-module-infra`、`yudao-module-member`、`yudao-module-product`、`yudao-module-system`、`yudao-module-trade-api` |
| Mall-Trade（`yudao-module-mall/yudao-module-trade`） | `yudao-module-member`、`yudao-module-pay`、`yudao-module-product`、`yudao-module-promotion`、`yudao-module-system`、`yudao-module-trade-api` |
| Mall-Trade（`yudao-module-mall/yudao-module-trade-api`） | — |
| Mall-Statistics（`yudao-module-mall/yudao-module-statistics`） | `yudao-module-member`、`yudao-module-pay`、`yudao-module-product`、`yudao-module-promotion`、`yudao-module-trade-api` |

## 2. 跨模块的数据引用

统计方式：实体字段 javadoc 中的 `{@link XxxDO}` 指向了另一个模块的实体。

| 引用方模块 | 被引用模块 | 引用列 |
|---|---|---|
| Mall-Product | Member | product_comment.user_id、product_favorite.user_id |
| Mall-Promotion | Member | promotion_coupon.user_id |
| Mall-Trade | Member | trade_after_sale.user_id、trade_after_sale_log.user_id、trade_brokerage_record.source_user_id、trade_brokerage_record.user_id、trade_brokerage_user.bind_user_id、trade_brokerage_withdraw.user_id、trade_cart.user_id、trade_order.user_id、trade_order_item.user_id、trade_order_log.user_id |
| Mall-Trade | Pay | trade_after_sale.pay_refund_id、trade_order.pay_order_id |
| Pay | Member | pay_wallet.user_id |

## 3. 逐表引用明细

| 模块 | 表 | 列引用（列 → 目标表） | 类注释提及 |
|---|---|---|---|
| AI | `ai_api_key` | — | — |
| AI | `ai_asr` | `user_id` → system_users；`model_id` → ai_model | — |
| AI | `ai_chat_conversation` | `user_id` → system_users；`role_id` → ai_chat_role；`model_id` → ai_model | — |
| AI | `ai_chat_message` | `conversation_id` → ai_chat_conversation；`user_id` → system_users；`role_id` → ai_chat_role；`model_id` → ai_model；`segment_ids` → ai_knowledge_segment；`request_id` → ai_request_log | — |
| AI | `ai_chat_role` | `user_id` → system_users；`model_id` → ai_model；`knowledge_ids` → ai_knowledge；`tool_ids` → ai_tool；`skill_ids` → ai_skill | — |
| AI | `ai_drama_audio` | `project_id` → ai_drama_project；`character_id` → ai_drama_character；`storyboard_id` → ai_drama_storyboard；`storyboard_ids` → ai_drama_storyboard；`music_id` → ai_music | — |
| AI | `ai_drama_canvas` | `project_id` → ai_drama_project | — |
| AI | `ai_drama_character` | `project_id` → ai_drama_project；`sample_audio_id` → ai_drama_audio | — |
| AI | `ai_drama_character_appearance` | `character_id` → ai_drama_character；`model_id` → ai_model | — |
| AI | `ai_drama_director` | `project_id` → ai_drama_project；`node_id` → ai_drama_canvas | — |
| AI | `ai_drama_location` | `project_id` → ai_drama_project；`model_id` → ai_model | — |
| AI | `ai_drama_motion_reference` | `project_id` → ai_drama_project | — |
| AI | `ai_drama_project` | `user_id` → system_users；`aesthetic_skill_id` → ai_skill；`director_skill_id` → ai_skill；`storyboard_skill_ids` → ai_skill | — |
| AI | `ai_drama_script` | `project_id` → ai_drama_project | — |
| AI | `ai_drama_storyboard` | `project_id` → ai_drama_project；`script_id` → ai_drama_script；`location_id` → ai_drama_location；`visual_asset_ids` → ai_drama_visual_asset；`video_model_id` → ai_model | — |
| AI | `ai_drama_video_submission` | `project_id` → ai_drama_project；`storyboard_id` → ai_drama_storyboard；`model_id` → ai_model | — |
| AI | `ai_drama_visual_asset` | `project_id` → ai_drama_project；`storyboard_id` → ai_drama_storyboard；`model_id` → ai_model | — |
| AI | `ai_image` | `model_id` → ai_model；`api_key_id` → ai_api_key | — |
| AI | `ai_knowledge` | `embedding_model_id` → ai_model | — |
| AI | `ai_knowledge_document` | `knowledge_id` → ai_knowledge | — |
| AI | `ai_knowledge_segment` | `knowledge_id` → ai_knowledge；`document_id` → ai_knowledge_document | — |
| AI | `ai_mind_map` | `user_id` → system_users；`model_id` → ai_model；`request_id` → ai_request_log | — |
| AI | `ai_model` | `key_id` → ai_api_key | — |
| AI | `ai_music` | `user_id` → system_users；`model_id` → ai_model；`api_key_id` → ai_api_key | — |
| AI | `ai_ocr` | `user_id` → system_users；`model_id` → ai_model | — |
| AI | `ai_ppt` | `user_id` → system_users；`chat_model_id` → ai_model；`image_model_id` → ai_model | — |
| AI | `ai_request_log` | `user_id` → system_users；`biz_id` → ai_chat_message / ai_mind_map / ai_write；`model_id` → ai_model | — |
| AI | `ai_skill` | — | — |
| AI | `ai_skill_file` | `skill_id` → ai_skill | — |
| AI | `ai_speech` | `user_id` → system_users；`model_id` → ai_model；`api_key_id` → ai_api_key | — |
| AI | `ai_tool` | — | — |
| AI | `ai_video` | `user_id` → system_users；`model_id` → ai_model；`api_key_id` → ai_api_key | — |
| AI | `ai_workflow` | — | — |
| AI | `ai_write` | `user_id` → system_users；`model_id` → ai_model；`request_id` → ai_request_log | — |
| AI1-SpringAI | `ai1_agent` | `provider_id` → ai1_provider；`model_id` → ai1_model；`knowledge_base_ids` → ai1_knowledge_base；`mcp_ids` → ai1_mcp；`skill_ids` → ai1_skill | — |
| AI1-SpringAI | `ai1_knowledge_base` | `embedding_provider_id` → ai1_provider；`embedding_model_id` → ai1_model | — |
| AI1-SpringAI | `ai1_knowledge_document` | `knowledge_base_id` → ai1_knowledge_base | — |
| AI1-SpringAI | `ai1_mcp` | — | — |
| AI1-SpringAI | `ai1_memory` | `agent_id` → ai1_agent；`user_id` → system_users；`last_message_id` → ai1_session_message | — |
| AI1-SpringAI | `ai1_model` | `provider_id` → ai1_provider | — |
| AI1-SpringAI | `ai1_provider` | — | — |
| AI1-SpringAI | `ai1_session` | `agent_id` → ai1_agent；`user_id` → system_users | — |
| AI1-SpringAI | `ai1_session_message` | `session_id` → ai1_session | — |
| AI1-SpringAI | `ai1_skill` | — | — |
| AI1-SpringAI | `ai1_skill_file` | `skill_id` → ai1_skill | — |
| IM | `im_channel` | — | — |
| IM | `im_channel_material` | `channel_id` → im_channel | — |
| IM | `im_channel_message` | `channel_id` → im_channel；`material_id` → im_channel_material | — |
| IM | `im_conversation_read` | `user_id` → system_users；`target_id` → im_channel / im_group / system_users；`message_id` → im_channel_message / im_group_message / im_private_message | — |
| IM | `im_face_pack` | — | — |
| IM | `im_face_pack_item` | — | — |
| IM | `im_face_user_item` | `user_id` → system_users | — |
| IM | `im_friend` | `user_id` → system_users；`friend_user_id` → system_users | — |
| IM | `im_friend_request` | `from_user_id` → system_users；`to_user_id` → system_users | — |
| IM | `im_group` | `owner_user_id` → system_users | — |
| IM | `im_group_member` | `group_id` → im_group；`user_id` → system_users；`inviter_user_id` → system_users | — |
| IM | `im_group_message` | `sender_id` → system_users；`group_id` → im_group；`receiver_user_ids` → system_users | — |
| IM | `im_group_request` | `group_id` → im_group；`user_id` → system_users | — |
| IM | `im_private_message` | `sender_id` → system_users；`receiver_id` → system_users | — |
| IM | `im_rtc_call` | `inviter_user_id` → system_users；`group_id` → im_group | — |
| IM | `im_rtc_participant` | `call_id` → im_rtc_call；`user_id` → system_users | — |
| IM | `im_sensitive_word` | — | — |
| Mall-Product | `product_brand` | — | — |
| Mall-Product | `product_browse_history` | — | — |
| Mall-Product | `product_category` | — | — |
| Mall-Product | `product_comment` | `user_id` → member_user；`order_id` → trade_order；`order_item_id` → trade_order_item；`spu_id` → product_spu；`sku_id` → product_sku；`reply_user_id` → system_users | — |
| Mall-Product | `product_favorite` | `user_id` → member_user；`spu_id` → product_spu | — |
| Mall-Product | `product_property` | — | — |
| Mall-Product | `product_property_value` | `property_id` → product_property | — |
| Mall-Product | `product_sku` | `spu_id` → product_spu | — |
| Mall-Product | `product_spu` | `category_id` → product_category；`brand_id` → product_brand；`delivery_template_id` → TradeDeliveryExpressTemplateDO | — |
| Mall-Promotion | `promotion_article` | `category_id` → promotion_article_category；`spu_id` → product_spu | — |
| Mall-Promotion | `promotion_article_category` | — | — |
| Mall-Promotion | `promotion_banner` | — | — |
| Mall-Promotion | `promotion_bargain_activity` | — | — |
| Mall-Promotion | `promotion_bargain_help` | `activity_id` → promotion_bargain_activity；`record_id` → promotion_bargain_record | — |
| Mall-Promotion | `promotion_bargain_record` | `activity_id` → promotion_bargain_activity | TODO |
| Mall-Promotion | `promotion_combination_activity` | `spu_id` → product_spu | — |
| Mall-Promotion | `promotion_combination_product` | — | — |
| Mall-Promotion | `promotion_combination_record` | `activity_id` → promotion_combination_activity | — |
| Mall-Promotion | `promotion_coupon` | `template_id` → promotion_coupon_template；`user_id` → member_user | — |
| Mall-Promotion | `promotion_coupon_template` | — | — |
| Mall-Promotion | `promotion_discount_activity` | — | — |
| Mall-Promotion | `promotion_discount_product` | `activity_id` → promotion_discount_activity；`spu_id` → product_spu；`sku_id` → product_sku | — |
| Mall-Promotion | `promotion_diy_page` | `template_id` → promotion_diy_template | — |
| Mall-Promotion | `promotion_diy_template` | — | — |
| Mall-Promotion | `promotion_kefu_conversation` | — | — |
| Mall-Promotion | `promotion_kefu_message` | `conversation_id` → promotion_kefu_conversation | — |
| Mall-Promotion | `promotion_point_activity` | — | — |
| Mall-Promotion | `promotion_point_product` | `activity_id` → promotion_point_activity | — |
| Mall-Promotion | `promotion_reward_activity` | — | — |
| Mall-Promotion | `promotion_seckill_activity` | — | — |
| Mall-Promotion | `promotion_seckill_config` | — | — |
| Mall-Promotion | `promotion_seckill_product` | `activity_id` → promotion_seckill_activity；`config_ids` → promotion_seckill_config | — |
| Mall-Statistics | `product_statistics` | — | — |
| Mall-Statistics | `trade_statistics` | — | — |
| Mall-Trade | `trade_after_sale` | `user_id` → member_user；`order_id` → trade_order；`order_item_id` → trade_order_item；`spu_id` → product_spu / trade_order_item；`sku_id` → product_sku；`audit_user_id` → system_users；`pay_refund_id` → pay_refund；`logistics_id` → LogisticsDO | `trade_order` |
| Mall-Trade | `trade_after_sale_log` | `user_id` → member_user / system_users；`after_sale_id` → trade_after_sale | — |
| Mall-Trade | `trade_brokerage_record` | `user_id` → member_user；`source_user_id` → member_user | — |
| Mall-Trade | `trade_brokerage_user` | `bind_user_id` → member_user | — |
| Mall-Trade | `trade_brokerage_withdraw` | `user_id` → member_user | — |
| Mall-Trade | `trade_cart` | `user_id` → member_user；`spu_id` → product_spu；`sku_id` → product_sku | — |
| Mall-Trade | `trade_config` | — | — |
| Mall-Trade | `trade_delivery_express` | — | — |
| Mall-Trade | `trade_delivery_express_template` | — | — |
| Mall-Trade | `trade_delivery_express_template_charge` | `template_id` → trade_delivery_express_template | — |
| Mall-Trade | `trade_delivery_express_template_free` | `template_id` → trade_delivery_express_template | — |
| Mall-Trade | `trade_delivery_pick_up_store` | — | — |
| Mall-Trade | `trade_order` | `user_id` → member_user；`brokerage_user_id` → trade_brokerage_user；`pay_order_id` → pay_order；`logistics_id` → trade_delivery_express；`pick_up_store_id` → trade_delivery_pick_up_store；`seckill_activity_id` → promotion_seckill_activity；`bargain_activity_id` → promotion_bargain_activity；`bargain_record_id` → promotion_bargain_record；`combination_activity_id` → promotion_combination_activity；`combination_head_id` → promotion_combination_record；`combination_record_id` → promotion_combination_record；`point_activity_id` → promotion_point_activity | — |
| Mall-Trade | `trade_order_item` | `user_id` → member_user；`order_id` → trade_order；`cart_id` → trade_cart；`spu_id` → product_sku；`sku_id` → product_sku；`after_sale_id` → trade_after_sale | — |
| Mall-Trade | `trade_order_log` | `user_id` → member_user / system_users；`order_id` → trade_order | — |
| Member | `member_address` | — | — |
| Member | `member_config` | — | — |
| Member | `member_experience_record` | `user_id` → member_user | — |
| Member | `member_group` | — | — |
| Member | `member_level` | — | — |
| Member | `member_level_record` | `user_id` → member_user；`level_id` → member_level | — |
| Member | `member_point_record` | `user_id` → member_user | — |
| Member | `member_sign_in_config` | — | — |
| Member | `member_sign_in_record` | — | — |
| Member | `member_tag` | — | — |
| Member | `member_user` | `level_id` → member_level；`group_id` → member_group | — |
| Pay | `pay_app` | — | — |
| Pay | `pay_channel` | `app_id` → pay_app | — |
| Pay | `pay_demo_order` | `pay_order_id` → pay_order | — |
| Pay | `pay_demo_withdraw` | `pay_transfer_id` → pay_transfer | — |
| Pay | `pay_notify_log` | `task_id` → pay_notify_task | — |
| Pay | `pay_notify_task` | `app_id` → pay_app；`data_id` → pay_order / pay_refund / pay_transfer | — |
| Pay | `pay_order` | `app_id` → pay_app；`channel_id` → pay_channel；`merchant_order_id` → pay_app；`extension_id` → pay_order_extension | — |
| Pay | `pay_order_extension` | `order_id` → pay_order；`channel_id` → pay_channel | — |
| Pay | `pay_refund` | `app_id` → pay_app；`channel_id` → pay_channel；`order_id` → pay_order；`merchant_order_id` → pay_app；`merchant_refund_id` → pay_app | — |
| Pay | `pay_transfer` | `app_id` → pay_app；`channel_id` → pay_channel；`merchant_transfer_id` → pay_app | — |
| Pay | `pay_wallet` | `user_id` → member_user / system_users | — |
| Pay | `pay_wallet_recharge` | `wallet_id` → pay_wallet；`pay_order_id` → pay_order；`pay_refund_id` → pay_refund | — |
| Pay | `pay_wallet_recharge_package` | — | — |
| Pay | `pay_wallet_transaction` | `wallet_id` → pay_wallet | — |

## 4. Mapper XML 引用的表

| Mapper XML | 引用的表 |
|---|---|
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/infra/ApiAccessLogStatisticsMapper.xml` | `infra_api_access_log` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/member/MemberStatisticsMapper.xml` | `member_user` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/pay/PayWalletStatisticsMapper.xml` | `pay_wallet_recharge`、`pay_wallet_transaction` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/product/ProductStatisticsMapper.xml` | `product_browse_history`、`product_favorite`、`product_spu`、`trade_after_sale`、`trade_cart`、`trade_order`、`trade_order_item` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/trade/AfterSaleStatisticsMapper.xml` | `trade_after_sale` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/trade/BrokerageStatisticsMapper.xml` | `trade_brokerage_record`、`trade_brokerage_withdraw` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/trade/TradeOrderStatisticsMapper.xml` | `trade_order` |
| `yudao-module-mall/yudao-module-statistics/src/main/resources/mapper/trade/TradeStatisticsMapper.xml` | `trade_statistics` |
| `yudao-module-mall/yudao-module-trade/src/main/resources/mapper/brokerage/BrokerageUserMapper.xml` | `trade_brokerage_record`、`trade_brokerage_user` |

以上 XML 引用的表里，不属于六个模块的有：`infra_api_access_log`（来自基线 system / infra 或 SQL 关键字，已逐个核对存在）。

## 5. 对安装顺序的结论

- 六个模块的表之间没有外键，建表顺序不影响导入结果；初始化数据也不跨模块引用，所以建表与初始化顺序只取决于模块部署顺序。
- Maven 依赖与候选顺序 System → Infra → Member → Pay → Mall → AI → AI1 → IM 一致：Mall 的子模块依赖 Member、Pay、System、Infra；AI、AI1、IM 只依赖 System、Infra；Member 与 Pay 互不依赖。
- 测试数据有跨模块引用（交易订单 → 会员 / 支付单 / 优惠券，IM → `system_users`），因此 `install-all.sh --with-test-data` 按 Member → Pay → Mall → IM → AI → AI1 导入；该顺序已在专用测试库实测通过。
- 运行期最明显的跨模块链路：商城下单（`trade_order`）→ 支付单（`pay_order`，通过 `merchant_order_id` 关联）→ 支付回调业务接口；订单会员来自 `member_user`；佣金提现 → `pay_transfer`。
