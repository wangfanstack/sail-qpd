# RuoYi-Vue-Pro 全模块 MySQL SQL 补全及测试数据生成实施计划

> **执行对象：** Claude Code（当前项目工作区）\
> **任务性质：** 数据库资产审计、SQL
> 补全、初始化数据与测试数据生成、自动化验证\
> **目标模块：**
> `yudao-module-ai`、`yudao-module-ai1-springai`、`yudao-module-im`、`yudao-module-mall`、`yudao-module-member`、`yudao-module-pay`\
> **核心原则：**
> 以当前项目源码为准；不依赖芋道星球附件；不修改上游业务代码；所有数据库验证仅在明确指定的独立测试库中执行。

------------------------------------------------------------------------

## 1. 任务目标

当前上游 RuoYi-Vue-Pro 项目主要提供
`yudao-module-system`、`yudao-module-infra` 的数据库
SQL。以下模块缺少可直接使用的 MySQL 建表 SQL、初始化数据或完整测试数据：

1.  `yudao-module-ai`
2.  `yudao-module-ai1-springai`
3.  `yudao-module-im`
4.  `yudao-module-mall`
5.  `yudao-module-member`
6.  `yudao-module-pay`

本任务需要基于当前工作区源码，补齐这些模块的数据库资产，最终交付：

-   各模块完整 MySQL DDL（建表、字段、主键、索引、约束等）。
-   模块运行必需的初始化数据 SQL。
-   开发和测试使用的业务测试数据 SQL。
-   全量安装脚本及使用说明。
-   数据库表清单、结构来源与差异报告。
-   模块和表之间的依赖关系文档。
-   SQL 导入、结构检查、数据关联检查及相关自动化测试结果。
-   SQL 自动化扫描/校验工具（先评估必要性；不得为实现工具而阻塞 SQL
    补全）。

**重要：**
不以历史统计数量作为完成目标。必须以当前源码中实际存在的表、Mapper
引用和 SQL 定义为准。现有测试 SQL
中的表数量仅作为审计线索，不代表最终生产表总数。

## 2. 执行前置要求

开始前必须阅读并遵守：

1. 项目根目录 `CLAUDE.md`（如存在）。
2. `skills/design/db-designer.md`（如存在）。
3. `docs/README.md`（如存在）。
4. 六个目标模块对应的
    `README.md`、`data-model.md`、`code-patterns.md`、`pitfalls.md`（如存在）。
5. 根 `pom.xml` 及各目标模块 `pom.xml`。
6.  当前数据库连接配置、MySQL 版本及 MyBatis-Plus 配置。

先检查以下现有 SQL 资产（路径不存在时记录，不得自行假设）：

``` text
script/sql/ruoyi-vue-pro.sql
script/sql/quartz.sql

yudao-module-ai/src/test/resources/sql/create_tables.sql
yudao-module-ai1-springai/src/test/resources/sql/create_tables.sql
yudao-module-im/src/test/resources/sql/create_tables.sql
yudao-module-mall/yudao-module-product/src/test/resources/sql/create_tables.sql
yudao-module-mall/yudao-module-promotion/src/test/resources/sql/create_tables.sql
yudao-module-mall/yudao-module-trade/src/test/resources/sql/create_tables.sql
yudao-module-member/src/test/resources/sql/create_tables.sql
yudao-module-pay/src/test/resources/sql/create_tables.sql
```

以上文件是待核实的候选来源。必须检查当前工作区实际路径，不得因为计划中列出就认定文件一定存在。

### 2.1 SQL 来源优先级

按以下优先级采集证据：

1.  与当前项目代码版本匹配、且项目有权使用的官方公开 SQL。
2.  当前项目已有 MySQL SQL。
3.  当前模块测试资源中的 `create_tables.sql`。
4.  Java Entity / DO、父类及 MyBatis-Plus 注解和配置。
5.  Mapper 接口及 Mapper XML。
6.  Service、Controller、单元测试和集成测试。
7.  项目文档及其他备份 SQL。

不得依赖需要会员权限而当前无法合法访问的附件；不得破解访问控制、盗用会员链接或伪造官方
SQL。可以使用公开源码和当前项目已有资源自行还原。

### 2.2 执行约束

-   不修改业务 Entity、Mapper、Mapper XML、Service、Controller。
-   不改变现有字段语义、表名或业务逻辑。
-   不随意增加 `tenant_id`、审计字段、逻辑删除字段。
-   不凭空增加索引、唯一约束或外键。
-   不把 H2 等测试数据库 SQL 原样当作 MySQL 正式 SQL。
- 不覆盖或重写现有
    `script/sql/ruoyi-vue-pro.sql`、`script/sql/quartz.sql`。
-   不将测试数据放入生产初始化流程。
-   不写入真实 API Key、支付密钥、商户证书或其他凭证。
-   不在未获明确授权的情况下对任何现有数据库执行
    `DROP`、`TRUNCATE`、覆盖或破坏性迁移。
-   不因追求"所有模块统一"而破坏模块现有设计差异。

特别注意：必须从当前源码确认各模块的基础 DO
类及租户字段策略。例如模块可能分别使用 `BaseDO`、`TenantBaseDO`
或其他父类；禁止机械套用统一字段规则。

------------------------------------------------------------------------

## 3. 输出目录规范

先读取项目现有数据库设计规范。若项目规范没有冲突要求，建议按以下结构组织；若已有规范明确规定命名或目录，应遵循项目规范并在报告中说明：

``` text
script/sql/
├── ruoyi-vue-pro.sql                 # 原有基线，不修改
├── quartz.sql                        # 原有基线，不修改
├── ai/
│   ├── YYYY_MM_DD-ai-create_table.sql
│   ├── YYYY_MM_DD-ai-init_data.sql
│   └── YYYY_MM_DD-ai-test_data.sql
├── ai1-springai/
│   ├── YYYY_MM_DD-ai1-create_table.sql
│   ├── YYYY_MM_DD-ai1-init_data.sql
│   └── YYYY_MM_DD-ai1-test_data.sql
├── im/
│   ├── YYYY_MM_DD-im-create_table.sql
│   ├── YYYY_MM_DD-im-init_data.sql
│   └── YYYY_MM_DD-im-test_data.sql
├── member/
│   ├── YYYY_MM_DD-member-create_table.sql
│   ├── YYYY_MM_DD-member-init_data.sql
│   └── YYYY_MM_DD-member-test_data.sql
├── pay/
│   ├── YYYY_MM_DD-pay-create_table.sql
│   ├── YYYY_MM_DD-pay-init_data.sql
│   └── YYYY_MM_DD-pay-test_data.sql
├── mall/
│   ├── YYYY_MM_DD-mall-product-create_table.sql
│   ├── YYYY_MM_DD-mall-promotion-create_table.sql
│   ├── YYYY_MM_DD-mall-trade-create_table.sql
│   └── YYYY_MM_DD-mall-test_data.sql
└── install/
    ├── install-all.sh
    ├── install-all.sql
    └── README.md
```

日期必须使用实际生成日期，不要照抄示例日期。

职责定义：

  文件类型         职责                             是否包含业务测试数据
  ---------------- -------------------------------- ----------------------
  `create_table`   创建表、字段、索引和约束         否
  `init_data`      模块正常运行所必需的基础数据     仅必要基础数据
  `test_data`      开发、演示、接口测试使用的数据   是

如果某模块没有必需初始化数据，应提供空脚本或在 README
中说明，不得为了形式完整插入无意义数据。

另生成审计文档：

``` text
docs/database/
├── README.md
├── table-inventory.md
├── table-dependencies.md
├── schema-source-analysis.md
├── schema-diff-report.md
├── test-data-design.md
└── validation-report.md
```

------------------------------------------------------------------------

## 4. Phase 1：全面扫描和数据库资产审计

**本阶段只分析，不修改业务代码，不批量生成最终 SQL。**

### 4.1 扫描范围

对六个目标模块及其子模块进行扫描：

-   所有 Java Entity / DO。
-   `@TableName`、`@TableId`、`@TableField` 等注解。
-   父类字段及继承关系。
-   MyBatis-Plus 全局配置、字段命名策略、ID 生成策略、逻辑删除配置。
-   Mapper 接口。
-   Mapper XML。
-   自定义 SQL、JOIN、子查询和动态 SQL。
-   测试代码及测试数据构造逻辑。
-   所有已有 `create_tables.sql`。
-   现有模块 SQL、备份 SQL。
-   Maven 模块依赖及模块间表引用。
-   数据模型文档。

### 4.2 表清单

生成 `docs/database/table-inventory.md`，至少包含：

  字段          说明
  ------------- -------------------------------------
  模块          所属模块
  表名          实际数据库表名
  Entity / DO   对应类全限定名
  数据来源      MySQL SQL、测试 SQL、Entity、XML 等
  字段数量      依据最终核实结果
  主键          主键字段及生成策略
  租户字段      是否存在及来源
  审计字段      creator、create_time 等实际字段
  逻辑删除      是否存在及配置
  索引          已确认的索引
  关联表        代码层面的逻辑关联
  完整性        完整 / 待补充 / 存在冲突

### 4.3 来源与差异分析

生成：

-   `schema-source-analysis.md`：每张表的结构证据及来源。
-   `schema-diff-report.md`：测试 SQL、已有 MySQL SQL、Entity、Mapper
    之间的差异。
-   `table-dependencies.md`：模块、表及业务关联依赖。

必须解释：

-   有 Entity 但没有建表 SQL 的情况。
-   有 Mapper 引用但没有找到对应表定义的情况。
-   测试 SQL 有表但没有找到当前 Entity 的情况。
-   同一张表在不同来源中的字段差异。
-   备份 SQL 与当前源码版本不一致的情况。

### 4.4 Phase 1 验收

-   所有扫描到的 Entity 均纳入清单。
-   所有 Mapper / XML 引用的表均有记录或明确解释。
-   所有测试 SQL 中的表均有记录或明确解释。
-   所有结构冲突均进入差异报告。
-   不以固定表数量凑数。
-   输出准确的实际表数量及统计口径。

完成后先输出 Phase 1 报告和待确认问题，再进入 Phase
2。对于证据充分且无冲突的事项可以继续；遇到会影响表结构正确性的关键歧义必须暂停并报告。

------------------------------------------------------------------------

## 5. Phase 2：还原完整 MySQL DDL

### 5.1 DDL 证据优先级

对每张表逐项核实：

1.  已有且版本匹配的 MySQL DDL。
2.  测试数据库 DDL（必须转换并验证）。
3.  Entity 注解和字段类型。
4.  父类字段、MyBatis-Plus 配置。
5.  Mapper XML 中实际使用的字段。
6.  Service 和测试代码体现的业务约束。

不得仅凭 Java 字段类型推断完整数据库定义。

### 5.2 必须还原的结构

-   表名和表注释。
-   字段名和字段注释。
-   MySQL 字段类型、长度和精度。
-   `NULL` / `NOT NULL`。
-   默认值。
-   主键和自增策略。
-   唯一索引、普通索引、复合索引。
-   逻辑删除字段。
-   租户字段。
-   创建人、创建时间、更新人、更新时间等实际审计字段。
-   JSON 字段及其序列化 / TypeHandler 方式。
-   其他源码明确要求的数据库约束。

### 5.3 类型映射

以下仅作为检查参考，最终必须遵循项目实际映射和数据库配置：

  Java 类型         MySQL 参考类型
  ----------------- ------------------------------------------------
  `Long`            `BIGINT`
  `Integer`         `INT`
  `Boolean`         按项目映射使用 `BIT(1)` 或 `TINYINT(1)`
  `String`          根据长度和用途选择 `VARCHAR` / `TEXT`
  `BigDecimal`      按金额或精度要求确定 `DECIMAL(p,s)`
  `LocalDateTime`   按项目约定使用 `DATETIME` 或其他匹配类型
  `LocalDate`       `DATE`
  List / 对象       根据实际 TypeHandler、序列化格式和查询需求确定

### 5.4 DDL 规则

-   使用项目实际支持的 MySQL 版本语法。
-   测试 SQL 中的 Identity、双引号标识符、H2 专用语法等必须正确转换。
-   不因 Java 字段存在就猜测长度。
-   不将 JSON 字段随意改成普通字符串字段。
-   不混淆逻辑删除字段和业务状态字段。
-   不给所有表强行添加外键；先核实项目原有设计。
-   不凭空创建索引；索引必须有现有 DDL、源码约束或查询需求证据。
-   不确定的结构必须标记为待确认，不得静默猜测。

每个模块生成独立 `create_table.sql`，并在报告中记录结构证据和待确认项。

### 5.5 Phase 2 验收

-   每张实际业务表都有 DDL，或有明确的排除理由。
-   字段、类型、默认值、主键及索引逐表核对。
-   不存在未经解释的 Entity / DDL 差异。
-   SQL 可在目标 MySQL 版本解析和执行。
-   原有业务代码未被修改。

------------------------------------------------------------------------

## 6. Phase 3：模块初始化数据

只生成模块正常运行必需的基础数据，不把演示数据混入初始化脚本。

建议检查范围：

  模块           可能需要检查的初始化数据
  -------------- --------------------------------------
  AI             模型分类、工具定义、必要默认配置
  AI1-SpringAI   必要的 Agent、Provider、模型基础配置
  IM             系统默认配置、必要频道或消息基础数据
  Member         会员等级、积分配置、必要字典
  Pay            支付应用、支付渠道及必要配置
  Mall           商品分类、必要字典、默认装修配置等

以上是检查方向，不代表每项都必须插入。以当前源码和运行要求为准。

安全要求：

-   不写入真实 API Key。
-   不写入真实支付密钥、商户证书。
-   不配置成可直接发起真实支付的渠道。
-   不假设用户已拥有某个 AI 服务商的凭证。
-   必须说明占位配置如何由部署者替换。
-   初始化数据应尽可能幂等，不能用忽略冲突的方式掩盖数据错误。

生成各模块 `init_data.sql` 和数据说明。

------------------------------------------------------------------------

## 7. Phase 4：业务测试数据

### 7.1 测试数据原则

-   只用于 DEV / TEST / 本地开发。
-   与初始化数据严格分离。
-   使用固定、可预测的测试 ID。
-   提供清理和重置方式。
-   所有引用必须指向有效记录。
-   遵循实际租户、用户和权限模型。
-   不伪造真实支付成功，不调用真实支付渠道。
-   不依赖外部 AI 服务即可完成数据库导入。
-   不因测试数据生成而修改业务代码。

### 7.2 各模块建议数据范围

#### AI

根据实际表结构检查并生成适用的：

-   AI API Key 测试配置。
-   AI Model。
-   AI Chat Role。
-   AI Tool。
-   AI Chat Conversation。
-   AI Chat Message。
-   AI Image。
-   AI Knowledge。
-   AI Write / Music 等业务数据。

API Key 只能使用明确的占位值，不得伪装成真实可用密钥。

#### AI1-SpringAI

根据实际表结构检查并生成适用的：

-   Provider。
-   Model。
-   Agent。
-   Knowledge Base。
-   Knowledge Document。
-   Session。
-   Session Message。
-   Memory。
-   MCP。
-   Skill。
-   Skill File。

所有租户数据必须正确关联
`tenant_id`（仅限实际表存在该字段的情况）。Provider、模型和 Agent
的配置不得要求真实外部服务才能完成导入。

#### IM

根据实际表结构检查并生成适用的：

-   用户。
-   好友关系。
-   好友申请。
-   群组。
-   群成员。
-   私聊消息。
-   群聊消息。
-   频道。
-   消息撤回、已读等相关记录。

用户 ID 必须与项目实际用户体系匹配，不得凭空假设用户存在。若需要依赖
System 用户，应明确列出前置数据及准备方式。

#### Member

根据实际表结构检查并生成适用的：

-   会员用户。
-   会员等级。
-   会员标签。
-   会员分组。
-   会员地址。
-   积分记录。
-   签到记录。

#### Pay

根据实际表结构检查并生成适用的：

-   支付应用。
-   支付渠道。
-   支付订单。
-   支付订单通知。
-   退款订单。
-   转账记录。
-   钱包。
-   钱包流水。

全部使用测试配置，不得产生真实扣款或转账。状态、金额及订单关联必须符合当前业务代码约束。

#### Mall

根据实际表结构检查并生成适用的：

-   商品分类。
-   商品品牌。
-   商品 SPU。
-   商品 SKU。
-   商品属性。
-   商品评价。
-   优惠券。
-   秒杀活动。
-   拼团活动。
-   满减活动。
-   交易订单。
-   订单商品。
-   售后订单。
-   物流记录。

必须保证：

-   SPU 与 SKU 正确关联。
-   订单关联有效会员。
-   订单商品关联有效商品及 SKU。
-   优惠券与活动、领取记录、使用记录符合业务模型。
-   订单金额、商品金额、优惠金额、实付金额符合业务计算关系。
-   不插入当前业务状态机不允许的状态组合。

### 7.3 建议数据规模

以下仅为开发测试规模建议，必须根据真实表结构调整：

  数据类型        建议数量
  ------------- ----------
  会员                  20
  商品 SPU              30
  商品 SKU              60
  商品分类              10
  优惠券                10
  交易订单              30
  支付订单              30
  IM 用户               10
  IM 群组                3
  AI 对话               10
  AI1 Agent              5
  AI1 Session           10

如果数据模型不支持某项数据，说明原因，不得为满足数量而生成无效记录。

生成 `test_data.sql`、清理 / 重置脚本和 `test-data-design.md`。

------------------------------------------------------------------------

## 8. Phase 5：模块依赖与全量安装脚本

先根据 Maven 依赖、Entity、Mapper、SQL
和业务引用核实依赖关系。不得把示意关系当作事实，也不得为了逻辑关联强行创建外键。

安装流程应复用现有 System / Infra SQL，不复制或重写原有基线。

候选执行顺序（必须经审计核实后确定）：

1.  System。
2.  Infra。
3.  Member。
4.  Pay。
5.  Mall。
6.  AI。
7.  AI1-SpringAI。
8.  IM。

生成：

``` text
script/sql/install/
├── install-all.sh
├── install-all.sql
└── README.md
```

要求：

-   `install-all.sh` 使用 MySQL CLI 按顺序导入 SQL。
-   数据库连接参数通过环境变量或安全配置传入，不得硬编码密码。
-   脚本必须检查命令执行失败并返回非零退出码。
-   默认不创建、删除或清空已有数据库。
-   必须明确目标数据库名称和 MySQL 版本。
-   `install-all.sql` 只能使用目标客户端支持的语法；不要在通用 SQL
    文件中随意使用仅 MySQL CLI 支持的 `SOURCE`。
-   提供从空库安装的说明。
-   初始化数据和测试数据应能独立选择，生产安装流程不得默认导入测试数据。

------------------------------------------------------------------------

## 9. Phase 6：自动化验证

### 9.1 数据库安全边界

必须使用明确指定的独立测试数据库，例如：

``` text
ruoyi_vue_pro_sql_test
```

执行前：

1.  检查连接目标。
2.  确认数据库名称。
3.  确认目标 MySQL 版本。
4.  确认该数据库是本任务专用测试库。
5.  不得根据现有配置自动推断某个数据库可以清空。

如需要创建测试库，应先检查目标名称并确认不存在数据风险。不得对开发、测试、生产数据库执行破坏性操作。

### 9.2 验证步骤

1.  在空测试库执行现有 System SQL。
2.  执行现有 Infra SQL。
3.  执行六个目标模块 DDL。
4.  执行初始化数据 SQL。
5.  按需执行测试数据 SQL。
6.  检查实际表数量。
7.  检查字段、类型、默认值。
8.  检查主键和索引。
9.  检查初始化数据。
10. 检查测试数据关联。
11. 检查重复执行行为。
12. 执行相关 Mapper 查询测试。
13. 执行相关模块单元测试。
14. 在依赖和配置齐全的情况下执行模块启动验证。

### 9.3 重复执行和数据重置

-   初始化数据必须设计可靠的幂等策略。
-   测试数据必须提供清理和重置方案。
-   不得简单地把所有 INSERT 改成 `INSERT IGNORE`。
-   不得用吞掉异常的方式宣称重复执行成功。
-   对固定测试 ID 的冲突必须明确检测和处理。
-   对清理脚本标注适用数据库和风险，默认不得自动清理非专用测试库。

### 9.4 验证报告

生成 `docs/database/validation-report.md`，至少包含：

-   测试数据库及 MySQL 版本。
-   实际执行的 SQL 文件及顺序。
-   创建成功的表数量。
-   DDL 执行失败项。
-   字段和索引检查结果。
-   初始化数据数量。
-   测试数据数量。
-   关联完整性检查结果。
-   Mapper 测试结果。
-   单元测试结果。
-   模块启动验证结果。
-   未完成项和原因。

不得用静态分析结果冒充真实 MySQL
执行结果；没有实际执行的测试必须标注"未执行"。

------------------------------------------------------------------------

## 10. SQL 自动化工具（非阻塞任务）

评估是否需要新增独立工具：

``` text
tools/sql-generator/
├── README.md
├── pom.xml
└── src/
    ├── main/java/
    └── test/java/
```

建议命令：

  命令                功能
  ------------------- --------------------------------
  `scan`              扫描 Entity、Mapper 和现有 SQL
  `report`            输出数据库结构审计报告
  `diff`              比较 Entity 与 SQL 结构
  `validate`          验证 SQL 语法和实际表结构
  `test-data-check`   检查测试数据关联

工具原则：

-   优先轻量实现。
-   不侵入业务模块。
-   不在应用运行时自动改库。
-   自动生成结果必须可人工审查。
-   不引入不必要的第三方依赖。
-   如果实现成本高，先完成 SQL
    和验证脚本，再将工具作为后续任务，不得阻塞本次交付。

------------------------------------------------------------------------

## 11. 最终验收清单

-   [ ] 所有实际 Entity 对应的数据库表均有 DDL，或有明确排除说明。
-   [ ] 所有 Mapper / XML 引用表均已核对。
-   [ ] 不存在未经解释的字段差异。
-   [ ] 字段类型、长度、默认值有明确依据。
-   [ ] 主键、索引和约束已逐表核对。
-   [ ] 租户字段遵循当前源码实际继承和映射规则。
-   [ ] 初始化数据与测试数据分离。
-   [ ] 测试数据关联完整。
-   [ ] 不包含真实 API Key 或支付凭证。
-   [ ] 目标 MySQL 版本导入通过。
-   [ ] 全量安装脚本从空测试库执行成功。
-   [ ] 重复导入及重置策略经过验证。
-   [ ] 相关 Mapper 和单元测试已执行或明确记录未执行原因。
-   [ ] 原有 System / Infra SQL 未被修改。
-   [ ] 业务代码未被修改。
-   [ ] 所有未解决问题均已记录。

## 12. Claude Code 执行指令

现在开始执行 **Phase 1：全面扫描和数据库资产审计**。

先阅读项目规范、检查当前工作区和所有候选 SQL
文件，建立真实的数据表清单及来源差异报告。

**不要跳过审计直接批量生成 SQL。**

Phase 1 完成后输出：

1.  扫描范围。
2.  实际发现的模块及表数量。
3.  各表结构来源。
4.  Entity / Mapper / SQL 差异。
5.  表依赖关系。
6.  无法确认的问题。
7.  下一阶段实施建议。

对不影响结构正确性的明确事项可以继续推进；遇到会改变表结构、数据语义或数据库安全边界的关键歧义，必须暂停并报告，等待确认。

完成一个 Phase 后更新报告和任务进度，再进入下一 Phase。最终只有在独立
MySQL 测试库真实导入和验证通过后，才能将任务标记为完成。
