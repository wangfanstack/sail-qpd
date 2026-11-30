# 验证报告（validation-report）

> **历史报告**：以下结果执行于 2026-11-27（AI 模块合并前，136 张模块表，server 仅装配 system/infra）。AI 并入 ai1 后表数变为 128、`yudao-server` 已装配五个模块，**本报告未重跑**，仅作历史记录，不代表当前脚本的验证结论。

> 记录在真实 MySQL 上的执行结果。**未实际执行的测试单独列出并标注「未执行」**，不用静态分析代替。
>
> 执行日期：2026-11-27　执行人：AI Assistant　脚本版本：`2026_11_27-*`

## 1. 环境

| 项 | 值 |
|---|---|
| 数据库 | MySQL 8.4.9（`127.0.0.1:3306`） |
| 专用测试库 | `qdp-pro`（专用测试库，字符集 `utf8mb4` / `utf8mb4_unicode_ci`；原名 `ruoyi_vue_pro_sql_test`，见第 8 节变更记录） |
| 客户端 | `mysql` 8.4（`C:/Program Files/MySQL/MySQL Server 8.4/bin/mysql.exe`） |
| 隔离说明 | 未连接、未修改开发库 `yudao`；测试库在执行前确认只包含基线表与本任务 136 张模块表，无其他业务数据，随后 drop / recreate |
| 导入方式 | `DB_NAME=qdp-pro ./script/sql/install/install-all.sh --create-database [--with-test-data]` |

## 2. 执行记录

| 步骤 | 命令 / 操作 | 结果 |
|---|---|---|
| 1 | `install-all.sh --create-database`（空库） | 成功，195 张表（基线 48 + Quartz 11 + 模块 136） |
| 2 | 重复执行同一命令（库非空） | **按设计失败**，退出码 1，提示「已有 195 张表…基线脚本包含 DROP TABLE」，未做任何写操作 |
| 3 | 各模块 `init_data.sql` 连续重复执行 2 次 | 成功，菜单 / 字典 / 配置行计数 3 次完全一致（幂等） |
| 4 | `install-all.sh --create-database --with-test-data`（重建空库） | 成功，测试数据 42 张表 560 行全部导入，无警告 |
| 5 | 执行 6 个 `*_test_data_clean.sql` | 成功，逐表自检 `COUNT(*)` 全部为 0 |
| 6 | 清理后重新导入测试数据 | 成功，行数与设计一致（见第 4 节） |
| 7 | `sqltool.py check-mapper-sql` | 47 条 Mapper 查询在真实库 `EXPLAIN` 全部通过 |
| 8 | `mvn -o -pl yudao-module-im -am -Dtest='Im*MapperTest' test` | 执行 39 个用例，39 个 error（原因见第 6 节，与本次 SQL 无关） |

## 3. 结构检查（information_schema 实测）

| 检查项 | 期望 | 实测 |
|---|---|---|
| 模块表数量 | 136 | 136 |
| 表无 `tenant_id` | 0 | 0 |
| 表缺审计列（creator / create_time / updater / update_time / deleted） | 0 | 0 |
| 表注释为空 | 0 | 0 |
| 列注释为空 | 0 | 0 |
| 模块表列总数 | — | 2323（1371 业务字段 + 136×7） |
| `JSON` 列 | 41 | 41 |
| 二级索引（去重后） | 173 | 173 |
| 唯一索引 | 13 | 13 |
| 普通索引首列不是 `tenant_id` | 0 | 0 |
| 无二级索引的表 | 26（配置类表） | 26 |

## 4. 数据一致性检查（真实 SQL JOIN 实测）

第一次带测试数据安装后执行下列检查，**全部返回 0**：

| 检查 | 结果 |
|---|---|
| 订单 `total_price` / `product_count` 与订单项汇总不一致 | 0 |
| 已支付订单找不到对应支付单，或金额 / 商户单号 / 状态不一致 | 0 |
| 未支付订单却带 `pay_order_id` | 0 |
| SPU 价格 ≠ SKU 最低价，或库存 ≠ SKU 库存合计 | 0 |
| SPU 的 SKU 数量 ≠ 2 | 0 |
| 分类 `parent_id` 找不到父分类 | 0 |
| 优惠券找不到模板 | 0 |
| 会员找不到等级 | 0 |
| 订单找不到会员 | 0 |
| 群成员找不到群或用户 | 0 |
| 私聊消息收发双方不存在 | 0 |
| AI1 会话找不到 Agent | 0 |
| AI 消息找不到对话 | 0 |
| 评价找不到订单项 | 0 |

测试数据行数（实测）：会员 20、等级 3、SPU 30、SKU 60、分类 10、优惠券 10、交易订单 30（订单项 60）、支付单 30、IM 用户 10、群组 3（成员 14）、AI 对话 10（消息 30）、AI1 Agent 5 / 会话 10 / 消息 30，合计 560 行。

## 5. 初始化数据检查

| 检查项 | 实测 |
|---|---|
| 基线 + 初始化后的 `system_menu` | 3473 行（基线 3451 + 本次新增 22） |
| `system_dict_type` | 464 行（+13） |
| `system_dict_data` | 2128 行（+66） |
| `pay_app` / `pay_channel` | 2 / 1 行（wallet、mall 应用 + wallet 渠道） |
| `trade_config` | 1 行（占位配置，功能全关） |
| `member_sign_in_config` | 7 行（第 1–7 天占位规则） |
| AI / AI1 / IM 初始化 | 空脚本（源码无必需初始化数据，理由写在各自文件头） |
| 重复执行 2 次后上述计数 | 完全不变 |

## 6. Mapper 与单元测试

### 6.1 Mapper 查询（真实 MySQL EXPLAIN）

`python tools/sql-generator/sqltool.py check-mapper-sql --db qdp-pro` 共提取 **47 条** `<select>` / `@Select` 语句（覆盖 mall 统计、交易、分销、IM 统计、AI1 首页等），逐条在真实库执行 `EXPLAIN`，**47/47 通过**，说明 Mapper 引用的表名、列名与生成的 DDL 一致。

### 6.2 单元测试（已执行，失败原因为测试基础设施）

命令与结果：

```text
mvn -o -pl yudao-module-im -am -Dtest='Im*MapperTest' -Dsurefire.failIfNoSpecifiedTests=false test
Tests run: 39, Failures: 0, Errors: 39, Skipped: 0
```

两类错误，均出现在 H2 内存库的测试上下文中，与本次交付的 MySQL DDL 无关（本次未修改任何 Java / XML / 测试代码）：

1. `Sequence "IM_PRIVATE_MESSAGE_SEQ" not found`：`@KeySequence` 依赖的 sequence 未在 H2 测试库创建；
2. `Result Maps collection does not contain value for cn.sailstack.framework.mybatis.core.util.CaseInsensitiveResultMap`：该 ResultMap 由业务侧配置注册，`BaseDbUnitTest` 上下文未加载。

因此「Mapper 单元测试通过」**未取得**；替代证据是 6.1 的真实 MySQL EXPLAIN 全通过。

### 6.3 启动检查：未执行

`yudao-server/pom.xml` 当前只依赖 `yudao-module-system` 与 `yudao-module-infra`，六个目标模块的依赖处于注释状态；启动服务不会创建或访问这 136 张表的 Mapper，无法验证本次 SQL。要执行启动检查需要先修改 `pom.xml` 与数据源配置，属于业务代码变更，本次未做。标记为**未执行**。

### 6.4 H2 与 MySQL 的往返测试：未执行

模块自带测试使用 H2（`src/test/resources/sql/create_tables.sql`），与 MySQL DDL 是两套结构，不能互相证明。本次以真实 MySQL 导入 + EXPLAIN 为准，未做 H2 对照。

## 7. 结论

- 136 张表的 MySQL DDL 可在 MySQL 8.4 上从空库一次性创建，无语法错误、无字符集问题；
- 初始化数据可重复执行，计数稳定；测试数据可导入、可清理、可重复导入；
- 安装脚本的空库保护、失败退出、密码脱敏（`MYSQL_PWD`）均按设计工作；
- Mapper 查询与 DDL 在真实库上一致（47/47）；
- 未通过项：Mapper 单元测试（H2 基础设施问题）、启动检查（模块未装配）——已在 6.2 / 6.3 明确标注，未用静态结论替代。

## 8. 变更记录

| 时间 | 变更 | 影响与复查结果 |
|---|---|---|
| 2026-11-27 19:35 | 专用测试库由 `ruoyi_vue_pro_sql_test` 更名为 `qdp-pro`：`CREATE DATABASE` + 188 条 `RENAME TABLE` 整体迁移，核对旧库为空后删除旧库 | 数据无损：`member_user` 20、`trade_order` 30、`pay_order` 30、`im_group` 3；模块表 173 个二级索引不变；14 项数据一致性检查全部为 0；Mapper `EXPLAIN` 47/47 通过；清理脚本守卫改为 `DATABASE() = 'qdp-pro'`，在事务内实测删除生效并可回滚 |
| 更名前（外部操作） | 库内 7 张演示表已被移除：`yudao_demo01_contact`、`yudao_demo02_category`、`yudao_demo03_course`、`yudao_demo03_grade`、`yudao_demo03_student`、`pay_demo_order`、`pay_demo_withdraw` | 当前库为 **188 张表**（基线 43 + Quartz 11 + 模块 134）。本文第 3、4 节的 136 / 195 是首次验证时的快照；建表脚本仍包含这 7 张表，是否从脚本中移除需业务确认 |

改名后的复查命令：

```bash
DB_NAME=qdp-pro ./script/sql/install/install-all.sh --dry-run
python tools/sql-generator/sqltool.py check-mapper-sql --db qdp-pro
```
