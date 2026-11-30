# 测试数据设计（test-data-design）

> 面向 DEV / TEST 环境，用于验证各模块 SQL 结构与业务查询。**不属于生产初始化数据**，禁止导入生产库。
>
> 生成器：`python tools/sql-generator/sqltool.py gen-test-data`；校验在生成阶段完成（列存在、NOT NULL、长度、JSON、引用、状态组合），未通过则不写文件。

## 1. 规模与口径

| 对象 | 计划规模 | 实际行数 | 说明 |
|---|---|---|---|
| 会员 | 20 | 20（`member_user`） | 3 个等级、2 个分组、3 个标签交叉分布 |
| 商品分类 | 10 | 10 | 3 个一级 + 7 个二级，`parent_id` 可追溯 |
| SPU | 30 | 30 | 分属 7 个二级分类、3 个品牌 |
| SKU | 60 | 60 | 每个 SPU 2 个（颜色黑 / 白），SPU 价格 = SKU 最低价 |
| 优惠券 | 10 | 10（`promotion_coupon`）+ 10 个模板 | 满减 / 折扣 × 固定日期 / 领取后生效 |
| 交易订单 | 30 | 30 + 60 个订单项 | 待支付 12、待发货 8、已发货 5、已完成 4、已取消 1 |
| 支付订单 | 30 | 30 | 17 笔对应已支付交易订单；13 笔独立演示单（未支付 5 / 成功 5 / 已退款 2 / 关闭 1） |
| IM 用户 | 10 | 10（`system_users`） | 写入真实用户体系，供好友 / 群 / 消息引用 |
| IM 群组 | 3 | 3 + 14 个成员 | 2 个自由加入、1 个需审批 |
| AI 对话 | 10 | 10 + 30 条消息 | 归属 admin 用户（`user_id = 1`） |
| AI1 Agent | 5 | 5 + 10 个会话 + 30 条消息 | 每个 Agent 2 个会话 |

合计 **42 张表、560 行**，分布如下：

| 模块 | 文件 | 行数 |
|---|---|---|
| Member | `script/sql/member/2026_11_27-member-test_data.sql` | 78 |
| Mall | `script/sql/mall/2026_11_27-mall-test_data.sql` | 260 |
| Pay | `script/sql/pay/2026_11_27-pay-test_data.sql` | 45 |
| IM | `script/sql/im/2026_11_27-im-test_data.sql` | 92 |
| AI | `script/sql/ai/2026_11_27-ai-test_data.sql` | 40 |
| AI1-SpringAI | `script/sql/ai1-springai/2026_11_27-ai1-test_data.sql` | 45 |

## 2. 固定 ID 区段

主键全部固定在下列区段，与业务自增 ID 隔离；清理脚本按区段删除，不依赖 `creator` 等可能被业务修改的标记。

| 表 | 区段 | 表 | 区段 |
|---|---|---|---|
| `member_level` | 1001–1003 | `promotion_coupon_template` | 6001–6010 |
| `member_tag` | 1101–1103 | `promotion_coupon` | 6101–6110 |
| `member_group` | 1201–1202 | `trade_delivery_express` | 9401–9402 |
| `member_user` | 10001–10020 | `trade_order` | 70001–70030 |
| `member_address` | 10101–10110 | `trade_order_item` | 71001–71099 |
| `member_point_record` | 10201–10220 | `trade_cart` | 72001–72005 |
| `member_experience_record` | 10301–10320 | `pay_order` | 80001–80030 |
| `product_category` | 1001–1010 | `pay_order_extension` | 81001–81003 |
| `product_brand` | 1101–1103 | `pay_refund` | 82001–82002 |
| `product_property` | 1201–1203 | `pay_wallet` | 83001–83005 |
| `product_property_value` | 1301–1307 | `pay_wallet_transaction` | 83101–83105 |
| `product_spu` | 20001–20030 | `system_users`（IM 测试用户） | 9101–9110 |
| `product_sku` | 30001–30060 | `im_group` | 9201–9203 |
| `product_comment` | 40001–40010 | `im_group_member` | 9301–9399 |
| `product_favorite` | 50001–50010 | `im_friend` | 9411–9499 |
| `product_browse_history` | 51001–51010 | `im_private_message` / `im_group_message` | 9501–9520 / 9601–9620 |
| `im_channel` | 9701–9702 | `im_channel_material` / `im_channel_message` | 9711–9714 / 9721–9724 |
| `im_conversation_read` | 9801–9805 | `ai_chat_conversation` / `ai_chat_message` | 10001–10010 / 10101–10130 |
| `ai1_agent` | 11001–11005 | `ai1_session` / `ai1_session_message` | 11101–11110 / 11201–11230 |

租户统一为 `tenant_id = 1`（基线默认租户「芋道源码」）。

## 3. 前置数据与准备方式

| 前置 | 来源 | 准备方式 |
|---|---|---|
| 租户 1、admin 用户（`system_users.id = 1`）、部门 103 | 基线 `ruoyi-vue-pro.sql` | 执行基线即可 |
| `pay_app` 11/12（wallet、mall）、`pay_channel` 11（wallet） | `pay/2026_11_27-pay-init_data.sql` | 执行 Pay 初始化数据 |
| 10 个 IM 用户（9101–9110） | 本测试数据集的 `system_users` 行 | 与真实用户体系一致，直接写入 `system_users`；密码哈希与基线 admin 相同（测试口令 `admin123`），仅测试环境使用 |
| 2 家快递公司（9401、9402） | 本测试数据集的 `trade_delivery_express` 行 | 已发货 / 已完成订单需要 `logistics_id`，因此作为测试前置数据写入，而不是放进生产初始化脚本 |

## 4. 业务一致性规则（生成时校验）

生成器在写文件前逐条校验，任何一条不满足就中止：

1. **列与类型**：每行显式列出列名；列必须存在于建表脚本；NOT NULL 且无默认值的列必须有值；字符串长度不得超过 `VARCHAR(n)`；`JSON` 列必须是合法 JSON。
2. **引用完整**：`REFERENCES` 表中定义的 55 组关系逐行检查目标存在（`parent_id = 0` 视为根节点）。
3. **金额**：订单 `total_price = Σ(订单项 pay_price)`，`product_count = Σ(订单项 count)`；SPU `price` = 该 SPU 最低 SKU 价，`stock` = SKU 库存合计。
4. **订单状态机**：
   - 待支付（0）：`pay_status = 0`、无 `pay_order_id` / `pay_time`；
   - 待发货（10）：已支付、有支付单与支付时间、无发货信息；
   - 已发货（20）：有 `delivery_time` / `logistics_id` / `logistics_no`，无 `receive_time`；
   - 已完成（30）：有 `receive_time` + `finish_time`；
   - 已取消（40）：有 `cancel_time` + `cancel_type`，且不标记已支付（测试数据不做「支付后取消退款」组合）。
5. **支付单状态**：未支付（0）不得有 `success_time`；已支付（10）/ 已退款（20）必须有 `success_time`；与交易订单对应时 `merchant_order_id = trade_order.no`、`price = trade_order.pay_price`。
6. **优惠券**：已使用（2）必须关联 `use_order_id`；本数据集只造未使用券，避免与订单金额耦合。
7. **不写入凭证**：AI / AI1 的 Provider、Model、Agent 不写 API Key；AI 对话使用模型名字符串（`gpt-4o-mini`）作为展示占位，不参与真实调用。
8. **虚构数据**：商品名、评价、机构名、手机号（138/139 号段测试号）、图片地址（`https://example.com/test/...`）全部为占位。

## 5. 使用与重置

```bash
# 全量安装并导入测试数据（专用测试库）
DB_NAME=qdp-pro DB_PASSWORD=****** \
  ./script/sql/install/install-all.sh --create-database --with-test-data

# 仅重置测试数据：先清理，再导入
mysql ... qdp-pro < script/sql/mall/2026_11_27-mall-test_data_clean.sql
mysql ... qdp-pro < script/sql/mall/2026_11_27-mall-test_data.sql
```

清理脚本带双保险：`DELETE` 只作用于固定 ID 区段 + `tenant_id = 1`，且必须同时满足

- `DATABASE() = 'qdp-pro'`（若测试库改名，请同步修改脚本中的库名判断）；
- 会话变量 `@ALLOW_TEST_DATA_CLEANUP = 1`（脚本首行设置；未设置时 `DELETE` 影响 0 行）。

脚本末尾附有逐表 `COUNT(*)` 自检，应全部为 0 行。

`*-create_table.sql` 是严格 DDL（不带 `IF NOT EXISTS`），重复执行会报「表已存在」，这是设计选择：避免静默复用结构不一致的旧表。需要重建时请重建测试库，而不是反复执行建表脚本。

## 6. 与生产初始化的边界

- 测试数据只出现在 `*-test_data.sql`，`install-all.sql` 与 `install-all.sh` 默认都不导入；
- `*-init_data.sql` 只包含运行必需的最小配置（支付应用、钱包渠道、签到规则等），不含演示商品 / 订单；
- 两个集合的文件名、目录、头部注释都标明了适用环境，避免混用。
