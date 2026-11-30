# 数据库脚本与结构审计（docs/database）

本目录是六个模块（AI、AI1-SpringAI、IM、Mall、Member、Pay）MySQL 脚本的入口与审计记录。脚本日期统一为 `2026_11_27`（实际生成日）。

## 1. 结论摘要

| 项 | 结果 |
|---|---|
| 表数量 | **136** 张（AI 34、AI1 11、IM 17、Mall 49、Member 11、Pay 14） |
| 建表脚本 | 9 个文件，2323 列，173 个二级索引（13 个唯一），41 个 `JSON` 列 |
| 结构来源 | 78 张有本模块测试 DDL、58 张仅 Entity；28 张另有历史官方 DDL 可交叉核对 |
| 初始化数据 | 只补基线缺失：菜单 22、字典类型 13、字典数据 66、必填配置行 11（其余模块为空脚本） |
| 测试数据 | 42 张表、560 行，固定 ID，可清理可重放 |
| 真实执行 | 已在 MySQL 8.4.9 专用库 `qdp-pro`（原名 `ruoyi_vue_pro_sql_test`）从空库安装通过，见 [validation-report.md](validation-report.md) |
| 待确认项 | 33 列（长度或 JSON 形态缺少权威依据），逐列标注在 DDL 行尾 |

## 2. 文件清单

### 2.1 建表脚本

| 模块 | 文件 | 表数 | 说明 |
|---|---|---|---|
| AI | `script/sql/ai/2026_11_27-ai-create_table.sql` | 34 | 含对话、绘画、音乐、视频、PPT、语音、OCR、ASR、漫剧 12 张表 |
| AI1 | `script/sql/ai1-springai/2026_11_27-ai1-create_table.sql` | 11 | Provider / Model / MCP / Skill / 知识库 / Agent / 会话 |
| IM | `script/sql/im/2026_11_27-im-create_table.sql` | 17 | 私聊、群聊、好友、群申请、表情、RTC、频道、已读位点、敏感词 |
| Mall | `script/sql/mall/2026_11_27-mall-product-create_table.sql` | 9 | 商品、SKU、分类、品牌、属性、评价、收藏、浏览记录 |
| Mall | `script/sql/mall/2026_11_27-mall-promotion-create_table.sql` | 23 | 优惠券、秒杀、拼团、砍价、满减、积分商城、装修、客服 |
| Mall | `script/sql/mall/2026_11_27-mall-trade-create_table.sql` | 15 | 订单、订单项、售后、佣金、购物车、交易配置、运费模板、自提点 |
| Mall | `script/sql/mall/2026_11_27-mall-statistics-create_table.sql` | 2 | 商品统计、交易统计（无测试 DDL，按 Entity + 统计 Mapper 还原） |
| Member | `script/sql/member/2026_11_27-member-create_table.sql` | 11 | 会员、地址、标签、等级、分组、配置、积分 / 经验 / 签到记录 |
| Pay | `script/sql/pay/2026_11_27-pay-create_table.sql` | 14 | 应用、渠道、支付单、退款、转账、钱包、充值、演示单 |

### 2.2 初始化数据（生产可用，幂等）

| 模块 | 文件 | 条数 | 内容 |
|---|---|---|---|
| AI | `script/sql/ai/2026_11_27-ai-init_data.sql` | 99 | 缺 13 个字典类型 + 64 条字典数据 + 22 个菜单 / 按钮 |
| AI1 | `script/sql/ai1-springai/2026_11_27-ai1-init_data.sql` | 0 | 空脚本，理由写在文件头 |
| IM | `script/sql/im/2026_11_27-im-init_data.sql` | 0 | 空脚本，理由写在文件头 |
| Mall | `script/sql/mall/2026_11_27-mall-init_data.sql` | 2 | `trade_order_type=4` 字典 + `trade_config` 占位配置 |
| Member | `script/sql/member/2026_11_27-member-init_data.sql` | 7 | 第 1–7 天签到规则占位配置 |
| Pay | `script/sql/pay/2026_11_27-pay-init_data.sql` | 4 | `pay_notify_type=3` 字典 + wallet / mall 支付应用 + wallet 渠道 |

> 基线 `script/sql/ruoyi-vue-pro.sql` 已自带绝大部分菜单与字典（3451 个菜单、451 个字典类型、2062 条字典数据）。初始化脚本采用「差集」策略：只补代码 / 前端实际使用、基线缺失的部分，已有数据一条不改。
> 每条数据在 SQL 注释中写明 `依据` 与 `替换方式`；菜单、字典为平台数据，配置行只写入默认租户 `tenant_id = 1`。

### 2.3 测试数据与清理（仅 DEV / TEST）

| 模块 | 数据 | 清理 |
|---|---|---|
| Member | `script/sql/member/2026_11_27-member-test_data.sql` | `…-test_data_clean.sql` |
| Mall | `script/sql/mall/2026_11_27-mall-test_data.sql` | 同上 |
| Pay | `script/sql/pay/2026_11_27-pay-test_data.sql` | 同上 |
| IM | `script/sql/im/2026_11_27-im-test_data.sql` | 同上 |
| AI | `script/sql/ai/2026_11_27-ai-test_data.sql` | 同上 |
| AI1 | `script/sql/ai1-springai/2026_11_27-ai1-test_data.sql` | 同上 |

规模、固定 ID 区段、状态机约束见 [test-data-design.md](test-data-design.md)。

### 2.4 安装

| 文件 | 用途 |
|---|---|
| `script/sql/install/install-all.sh` | 从空库按顺序导入基线 + Quartz + 各模块建表 + 初始化数据；可选 `--with-test-data` |
| `script/sql/install/install-all.sql` | 与 sh 等价的一次性 SQL（不含 `SOURCE`，不含测试数据），供只能执行单文件的环境使用 |
| `script/sql/install/README.md` | 环境变量、执行顺序、占位配置替换、回滚说明 |

### 2.5 审计文档

| 文件 | 内容 |
|---|---|
| [table-inventory.md](table-inventory.md) | 136 张表逐表清单：DO、来源、字段数、主键、租户 / 审计 / 逻辑删除、索引、关联表、完整性 |
| [schema-source-analysis.md](schema-source-analysis.md) | 每列的取值依据与判定规则（类型、长度、可空性、默认值、索引） |
| [schema-diff-report.md](schema-diff-report.md) | Entity / 测试 DDL / 历史官方 DDL / 生成 DDL 的逐表差异与 33 个待确认列 |
| [table-dependencies.md](table-dependencies.md) | 表间依赖、模块依赖、安装顺序验证、Mapper XML 引用的表 |
| [test-data-design.md](test-data-design.md) | 测试数据规模、ID 区段、引用与状态规则、重置方式 |
| [validation-report.md](validation-report.md) | 真实 MySQL 执行结果（结构、索引、数据、幂等、EXPLAIN、未执行项） |

## 3. 快速开始

```bash
# 1. 全新库（脚本不创建数据库，除非显式允许）
DB_NAME=yudao_dev DB_PASSWORD=****** ./script/sql/install/install-all.sh --create-database

# 2. 开发 / 测试库，附带测试数据
DB_NAME=yudao_dev DB_PASSWORD=****** ./script/sql/install/install-all.sh --create-database --with-test-data

# 3. 只预览步骤
DB_NAME=yudao_dev ./script/sql/install/install-all.sh --dry-run
```

手工执行顺序（与脚本一致）：

```text
ruoyi-vue-pro.sql（System + Infra + 菜单字典）
quartz.sql
member   create_table → init_data
pay      create_table → init_data
mall     product → promotion → trade → statistics → init_data
ai       create_table → init_data
ai1      create_table → init_data
im       create_table → init_data
[可选]   member → pay → mall → im → ai → ai1 的 test_data
```

顺序依据：Mall 依赖 Member（会员）、Pay（支付单 / 钱包）、Promotion（优惠券），统计模块依赖商品 / 交易；AI / AI1 依赖 System 用户；IM 依赖 System 用户。Pay 的初始化数据只依赖自身表，因此放在 Member 之后、Mall 之前均可（脚本按上表顺序执行，已验证）。

## 4. 结构判定规则（摘要）

完整规则与逐列证据见 [schema-source-analysis.md](schema-source-analysis.md)。

1. **来源优先级**：版本匹配的官方公开 SQL → 项目现有 MySQL SQL → 模块测试 `create_tables.sql` → DO / 父类 / MyBatis-Plus 注解 → Mapper / XML → Service / Controller / 测试 → 文档或备份 SQL。
2. **租户字段**：以源码为准。`TenantDatabaseInterceptor#computeIgnoreTable` 只对带 `@TenantIgnore` 的实体跳过租户过滤，六个模块没有任何 DO 使用该注解，且 `yudao.tenant.ignore-tables` 为空 —— 因此 **136 张表全部带 `tenant_id BIGINT NOT NULL DEFAULT 0`**。部分模块 `pitfalls.md` 里「BaseDO 不拼租户条件」的说法与源码不符，未修改文档，仅在此记录。
3. **主键**：`id BIGINT NOT NULL AUTO_INCREMENT`（MySQL 下 MyBatis-Plus `id-type: NONE` 会切换为 `AUTO`）。
4. **审计与逻辑删除**：`creator` / `create_time` / `updater` / `update_time` / `deleted BIT(1) DEFAULT b'0'`，与 `BaseDO` + `DefaultDBFieldHandler` 一致。
5. **类型**：`Long→BIGINT`、`Integer→INT`、`Boolean→BIT(1)`、`LocalDateTime→DATETIME`、`LocalDate→DATE`、`LocalTime→TIME`、`Double→DOUBLE`；H2 的 `tinyint/bigint/number` 统一为 `INT`；`varchar(65535)` 在 utf8mb4 下非法，改 `MEDIUMTEXT`。
6. **长度**：测试 DDL → 历史官方 DDL → 请求对象 `@Size` / `@Length` → 同名参照 → 无依据时取默认值并标注「待确认」。不因 Java 字段存在就猜长度。
7. **JSON**：`JacksonTypeHandler` / `PayClientConfigTypeHandler` 列用原生 `JSON`（测试 DDL 给了 varchar 的保留 varchar）；`Long/Integer/StringListTypeHandler` 是逗号分隔字符串，不是 JSON，未误改。
8. **可空性**：只有测试 DDL 明确 `NOT NULL` 且有默认值、历史官方 DDL 为 `NOT NULL`、或项目规范要求时才设 `NOT NULL`；其余可空。原因：MyBatis-Plus 默认 `NOT_NULL` 插入策略会省略 null 字段，严格模式下 `NOT NULL` 无默认值会直接插入失败。
9. **索引**：只建有三类证据的索引 —— 测试 DDL 的唯一约束、源码依赖唯一键抛 `DuplicateKeyException`、Mapper 等值查询；普通索引首列统一 `tenant_id`。证据写在该行行尾注释。不为「看起来会查」凭空加索引。

## 5. 待确认项

共 **33 列**，全部在 DDL 行尾与 [schema-diff-report.md](schema-diff-report.md) 第 4 节列出，主要是两类：

- **长文本 / 列表长度无权威依据**：`ai_chat_conversation.system_message`、`ai_chat_message.reasoning_content/segment_ids`、`ai_drama_script.source_material/worldbuilding`、`ai_drama_storyboard.source_text/scene_text`、`ai_workflow.graph`、`promotion_diy_page/template.property`、`promotion_*_product_scope_values`、`promotion_seckill_*_config_ids`、`trade_after_sale` 的 5 个文本列、运费模板 `area_ids`、自提点 `verify_user_ids`、`trade_order.user_remark/logistics_no/give_coupon_ids`；
- **文件名等外部输入**：`ai_asr.file_name`、`ai_ocr.file_name`、`promotion_article.author`、`promotion_banner.memo`。

处理方式：给出可用取值（`VARCHAR(255/500/1000)` 或 `MEDIUMTEXT`），并在注释标注「待确认」，不静默当作确定结论。上线前如拿到官方 DDL 或业务确认，改 `tools/sql-generator/spec/ddl.json` 后重新生成即可。

## 6. 已知差异与风险

| 事项 | 说明 | 处理 |
|---|---|---|
| 模块文档表数量过期 | `docs/README.md` 仍写 pay 9、mall 12、ai 14 等；实际为 pay 14、mall 49、ai 34 | 未改动原文档，以 [table-inventory.md](table-inventory.md) 为准 |
| `pitfalls.md` 租户说法矛盾 | ai / member / mall 的 `pitfalls.md` 称 BaseDO 不会拼租户条件，im 的称会；源码支持后者 | 以源码为准，136 张表都建 `tenant_id`；文档未改 |
| `promotion_seckill_product` 回读隐患 | DO 的 `configIds` 用了 `LongListTypeHandler`，但 `@TableName` 未开 `autoResultMap`，查询回读可能拿不到列表 | 属既有代码问题，本次未修改；DDL 仍按字符串列建 |
| `../../backend/sql/mall.sql` | 14 MB 的旧 PHP / webman 数据库导出（`webdatabase`），表名与本项目无关；`backend/sql/mall_backup.sql` 不存在 | 未使用、未覆盖任何结构 |
| 建表脚本不可重复执行 | 严格 `CREATE TABLE`（无 `IF NOT EXISTS`），重复执行报「表已存在」 | 有意为之，避免静默复用结构不一致的旧表；重建请重建测试库 |
| 单元测试 / 启动检查 | H2 测试基础设施缺 sequence 与 ResultMap；`yudao-server` 未装配六个模块 | 在 [validation-report.md](validation-report.md) 标注「未执行 / 失败原因」，未伪造通过 |
| `script/**`、`docs/**` 曾整体被 `.gitignore` 忽略 | 会导致脚本与文档不进入版本库 | 已移除这两条规则并纳入版本控制；`script/docker-compose/.env` 仍由该目录的 `.gitignore` 忽略 |

## 7. 工具（`tools/sql-generator`）

纯 Python 标准库，不参与 Maven 构建，不修改业务代码；详见 `tools/sql-generator/README.md`。

```bash
python tools/sql-generator/sqltool.py scan                 # 表清单统计
python tools/sql-generator/sqltool.py worklist --out x.tsv # 逐列证据
python tools/sql-generator/sqltool.py gen-ddl --check      # 建表脚本与 spec 是否一致
python tools/sql-generator/sqltool.py init-gap             # 菜单 / 字典缺口
python tools/sql-generator/sqltool.py gen-init --check     # 初始化脚本是否一致
python tools/sql-generator/sqltool.py gen-test-data --check# 测试数据是否一致
python tools/sql-generator/sqltool.py gen-install-sql      # 拼装 install-all.sql
python tools/sql-generator/sqltool.py check-mapper-sql --db <测试库>  # EXPLAIN 校验
python tools/sql-generator/sqltool.py gen-docs             # 重新生成审计文档
```

## 8. 回滚

- **建表**：脚本不包含 `DROP`；需要回退时按模块逐表 `DROP TABLE`（仅测试库），或用备份恢复。
- **初始化数据**：每个 `init_data.sql` 末尾附有按主键回滚的 `DELETE`（注释状态），确认数据未被业务修改后手工执行；回滚菜单后需清理菜单缓存并重新登录。
- **测试数据**：执行同目录 `*_test_data_clean.sql`，受库名与会话变量双重限制。
- **数据库**：安装脚本不删除数据库；`--allow-non-empty` 只允许在非空库上执行基线脚本（会 `DROP TABLE IF EXISTS` 同名表），不会 `DROP DATABASE`。
