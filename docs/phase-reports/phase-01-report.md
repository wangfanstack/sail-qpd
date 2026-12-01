# 阶段 1 报告：领域模型、数据库和配置基础

> 日期：2026-12-01　分支：`main`（HEAD `972e8c0a`）　状态：**本阶段全部改动未提交**
> 依据：`docs/AI可执行研发计划.md` 阶段 1；设计：`docs/architecture-proposal.md`（V1.3）
> 结论一句话：代码与脚本完成，编译与单测通过；**数据库脚本尚未在任何 MySQL 上执行**，验收项「迁移可在本地/测试库执行并验证」与「权限模型生效」待授权执行后确认。

## 1. 改动文件

### 1.1 修改的已跟踪文件（10 个，+69 / −11 行）

| 文件 | 改动 |
| --- | --- |
| `pom.xml` | `<modules>` 增加 `yudao-module-bonus` |
| `yudao-server/pom.xml` | 增加 `yudao-module-bonus` 依赖 |
| `yudao-server/src/main/resources/application.yaml` | 新增 `yudao.bonus.*` 配置段（总开关、影子模式、四类任务开关、旧分销开关、业务时区；除影子模式外默认关闭） |
| `.gitignore` | 为 `script/sql/bonus/` 增加例外使其入库；修正与规则矛盾的注释 |
| `yudao-framework/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/config/IdTypeEnvironmentPostProcessor.java` | 「序列主键」数据库集合移除 `DbType.H2`（**公共模块改动，超出批准清单，见 §5.1**） |
| `yudao-module-member/src/test/resources/sql/create_tables.sql` | 增加 `member_referral` 的 H2 建表 |
| `yudao-module-member/src/test/resources/sql/clean.sql` | 增加 `member_referral` 清理 |
| `AGENTS.md` | 模块表增加 bonus 与依赖说明；新增奖金脚本目录说明；模块文档数改为 8；版本号更正为 `2026.11-SNAPSHOT` |
| `CLAUDE.md` | 模块列表增加 bonus；模块数改为 8 |
| `docs/README.md` | 模块索引、依赖图、数据模型统计增加 bonus；合计改为 8 个模块 / 116 个文件；补充三份阶段 0 文档的指引 |

### 1.2 新增文件（99 个，另有本报告 `docs/phase-reports/phase-01-report.md`）

**文档（8 个）**

| 文件 | 用途 |
| --- | --- |
| `docs/implementation-audit.md` | 阶段 0 审计报告（V1.2） |
| `docs/architecture-proposal.md` | 架构方案（V1.3，含阶段 1 偏差同步） |
| `docs/business-open-questions.md` | 业务确认单（V1.2，BQ-06、BQ-11 已关闭） |
| `docs/modules/bonus/README.md` | 模块概述、功能点状态、目录、API 索引、依赖 |
| `docs/modules/bonus/api-config.md` | 三个配置接口的入参、权限、错误码、配置项 |
| `docs/modules/bonus/data-model.md` | 12 张表的列、约束、关系 |
| `docs/modules/bonus/code-patterns.md` | 只追加保护、版本化配置、账务唯一键、金额计算的写法 |
| `docs/modules/bonus/pitfalls.md` | 阶段 1 实测的踩坑点 |

**数据库脚本（15 个）**

| 文件 | 用途 |
| --- | --- |
| `script/sql/bonus/2026_12_01-member_referral-create_table.sql` | 会员推荐关系（member 模块） |
| `script/sql/bonus/2026_12_01-bonus_member_identity-create_table.sql` | 会员奖金身份 |
| `script/sql/bonus/2026_12_01-bonus_identity_event-create_table.sql` | 身份事件（只追加） |
| `script/sql/bonus/2026_12_01-bonus_product_rule_version-create_table.sql` | 商品奖金规则版本 |
| `script/sql/bonus/2026_12_01-bonus_exchange_rate_version-create_table.sql` | PV 换算率版本 |
| `script/sql/bonus/2026_12_01-bonus_rule_version-create_table.sql` | 奖金规则版本 |
| `script/sql/bonus/2026_12_01-bonus_order_snapshot-create_table.sql` | 订单支付快照 |
| `script/sql/bonus/2026_12_01-bonus_order_item_snapshot-create_table.sql` | 订单明细快照 |
| `script/sql/bonus/2026_12_01-bonus_calculation_record-create_table.sql` | 奖金计算记录（含生成列唯一键） |
| `script/sql/bonus/2026_12_01-bonus_ledger_entry-create_table.sql` | 账本流水 |
| `script/sql/bonus/2026_12_01-bonus_account-create_table.sql` | 会员奖金账户 |
| `script/sql/bonus/2026_12_01-bonus_operation_log-create_table.sql` | 后台操作审计日志 |
| `script/sql/bonus/2026_12_01-bonus-phase1-menu.sql` | 菜单 5 条 + 按钮权限 6 条（幂等） |
| `script/sql/bonus/rollback/2026_12_01-bonus-phase1-rollback.sql` | 回滚脚本（破坏性，文件头写明适用条件） |
| `script/sql/bonus/README.md` | 执行顺序、前置条件、验证方法、回滚限制、当前未执行状态 |

**member 模块（10 个）**

| 文件 | 用途 |
| --- | --- |
| `…/member/enums/MemberReferralSourceEnum.java` | 推荐关系来源（注册绑定 / 后台修正） |
| `…/member/dal/dataobject/referral/MemberReferralDO.java` | 推荐关系 DO |
| `…/member/dal/mysql/referral/MemberReferralMapper.java` | 按会员查、按推荐人查（全部 / 仅有效，按绑定时间升序） |
| `…/member/service/referral/MemberReferralService.java` | 只读 Service 接口 |
| `…/member/service/referral/MemberReferralServiceImpl.java` | 只读 Service 实现（绑定与修正留到阶段 2） |
| `…/member/api/referral/MemberReferralApi.java` | 跨模块门面 |
| `…/member/api/referral/MemberReferralApiImpl.java` | 门面实现 |
| `…/member/api/referral/dto/MemberReferralRespDTO.java` | 跨模块 DTO |
| `…/member/convert/referral/MemberReferralConvert.java` | MapStruct 转换 |
| `…/member/src/test/java/…/service/referral/MemberReferralServiceImplTest.java` | 4 个用例：唯一性、排序、无效过滤 |

（`…` = `yudao-module-member/src/main/java/cn/sailstack/module/member`）

**bonus 模块（66 个）**

| 文件（前缀 `yudao-module-bonus/`） | 用途 |
| --- | --- |
| `pom.xml` | 模块 POM；依赖 system、member、product 与各 starter |
| `src/main/java/cn/sailstack/module/bonus/enums/ErrorCodeConstants.java` | 错误码，段 `1_020` |
| `…/enums/BonusIdentityTypeEnum.java` | 身份：普通 / 分销员 / 老板 |
| `…/enums/BonusIdentityEventTypeEnum.java` | 身份事件类型 |
| `…/enums/BonusTypeEnum.java` | 奖金类型：直推 / 增量 / 平级 / 帮扶 |
| `…/enums/BonusCalcStatusEnum.java` | 计算记录状态 |
| `…/enums/BonusLedgerEntryTypeEnum.java` | 账本流水类型 |
| `…/enums/BonusSnapshotStatusEnum.java` | 快照状态 |
| `…/enums/BonusOperateSourceEnum.java` | 操作来源：后台 / 系统 |
| `…/enums/BonusOperateResultEnum.java` | 操作结果 |
| `…/dal/dataobject/identity/BonusMemberIdentityDO.java` | 会员奖金身份 |
| `…/dal/dataobject/identity/BonusIdentityEventDO.java` | 身份事件 |
| `…/dal/dataobject/config/BonusProductRuleVersionDO.java` | 商品奖金规则版本 |
| `…/dal/dataobject/config/BonusExchangeRateVersionDO.java` | PV 换算率版本 |
| `…/dal/dataobject/config/BonusRuleVersionDO.java` | 奖金规则版本 |
| `…/dal/dataobject/snapshot/BonusOrderSnapshotDO.java` | 订单支付快照 |
| `…/dal/dataobject/snapshot/BonusOrderItemSnapshotDO.java` | 订单明细快照 |
| `…/dal/dataobject/ledger/BonusCalculationRecordDO.java` | 奖金计算记录 |
| `…/dal/dataobject/ledger/BonusLedgerEntryDO.java` | 账本流水 |
| `…/dal/dataobject/ledger/BonusAccountDO.java` | 会员奖金账户 |
| `…/dal/dataobject/log/BonusOperationLogDO.java` | 操作审计日志 |
| `…/dal/mysql/identity/BonusMemberIdentityMapper.java` | 身份查询 |
| `…/dal/mysql/identity/BonusIdentityEventMapper.java` | 事件查询（幂等键、按会员时间线） |
| `…/dal/mysql/config/BonusProductRuleVersionMapper.java` | 分页、按 SKU 取最大版本号 |
| `…/dal/mysql/config/BonusExchangeRateVersionMapper.java` | 分页、最大版本号 |
| `…/dal/mysql/config/BonusRuleVersionMapper.java` | 分页、最大版本号 |
| `…/dal/mysql/snapshot/BonusOrderSnapshotMapper.java` | 按订单查快照 |
| `…/dal/mysql/snapshot/BonusOrderItemSnapshotMapper.java` | 按订单查明细快照 |
| `…/dal/mysql/ledger/BonusCalculationRecordMapper.java` | 幂等键、按来源订单查询 |
| `…/dal/mysql/ledger/BonusLedgerEntryMapper.java` | 幂等键、流水号查询 |
| `…/dal/mysql/ledger/BonusAccountMapper.java` | 按会员查账户 |
| `…/dal/mysql/log/BonusOperationLogMapper.java` | 按业务对象查日志 |
| `…/framework/config/BonusProperties.java` | `yudao.bonus.*` 配置项 |
| `…/framework/mybatis/core/BonusAppendOnlyInnerInterceptor.java` | 只追加保护：拦截 8 张表的更新 / 删除 |
| `…/framework/mybatis/config/BonusMybatisConfiguration.java` | 把拦截器挂到全局拦截器链（`@Lazy(false)`） |
| `…/framework/web/config/BonusWebConfiguration.java` | API 分组 `bonus` |
| `…/service/calculation/BonusCalculator.java` | 纯函数计算器（PV、金额、舍入、比例选择、增量奖资格） |
| `…/service/log/BonusOperationLogService.java` | 审计日志接口与常量 |
| `…/service/log/BonusOperationLogServiceImpl.java` | 审计日志实现（自动补操作人、来源 IP） |
| `…/service/config/BonusProductRuleService.java` | 商品奖金规则接口 |
| `…/service/config/BonusProductRuleServiceImpl.java` | 新增版本（校验商品、版本号递增、写审计） |
| `…/service/config/BonusExchangeRateService.java` | PV 换算率接口 |
| `…/service/config/BonusExchangeRateServiceImpl.java` | 新增版本 |
| `…/service/config/BonusRuleVersionService.java` | 奖金规则接口 |
| `…/service/config/BonusRuleVersionServiceImpl.java` | 新增版本 |
| `…/convert/config/BonusConfigConvert.java` | MapStruct 转换 |
| `…/controller/admin/config/BonusProductRuleController.java` | `/bonus/product-rule`：create、get、page |
| `…/controller/admin/config/BonusExchangeRateController.java` | `/bonus/exchange-rate`：create、get、page |
| `…/controller/admin/config/BonusRuleVersionController.java` | `/bonus/rule-version`：create、get、page |
| `…/controller/admin/config/vo/productrule/BonusProductRuleCreateReqVO.java` | 新增请求 |
| `…/controller/admin/config/vo/productrule/BonusProductRulePageReqVO.java` | 分页请求 |
| `…/controller/admin/config/vo/productrule/BonusProductRuleRespVO.java` | 响应 |
| `…/controller/admin/config/vo/exchangerate/BonusExchangeRateCreateReqVO.java` | 新增请求 |
| `…/controller/admin/config/vo/exchangerate/BonusExchangeRatePageReqVO.java` | 分页请求 |
| `…/controller/admin/config/vo/exchangerate/BonusExchangeRateRespVO.java` | 响应 |
| `…/controller/admin/config/vo/ruleversion/BonusRuleVersionCreateReqVO.java` | 新增请求 |
| `…/controller/admin/config/vo/ruleversion/BonusRuleVersionPageReqVO.java` | 分页请求 |
| `…/controller/admin/config/vo/ruleversion/BonusRuleVersionRespVO.java` | 响应 |
| `src/test/resources/application-unit-test.yaml` | 单测配置（H2） |
| `src/test/resources/logback.xml` | 单测日志配置 |
| `src/test/resources/sql/create_tables.sql` | 11 张表的 H2 建表 |
| `src/test/resources/sql/clean.sql` | 单测后清理 |
| `src/test/java/…/dal/mysql/BonusLedgerConstraintTest.java` | 12 个用例：只追加阻断、唯一键 |
| `src/test/java/…/service/calculation/BonusCalculatorTest.java` | 23 个用例：精度与舍入边界、计奖规则 |
| `src/test/java/…/service/config/BonusProductRuleServiceImplTest.java` | 7 个用例 |
| `src/test/java/…/service/config/BonusRateAndRuleVersionServiceImplTest.java` | 4 个用例 |

（`…` = `src/main/java/cn/sailstack/module/bonus`；测试路径的 `…` = `cn/sailstack/module/bonus`）

## 2. 数据库变更（仅脚本，未执行）

| 类别 | 内容 |
| --- | --- |
| 新建表 12 张 | `member_referral`；`bonus_member_identity`、`bonus_identity_event`、`bonus_product_rule_version`、`bonus_exchange_rate_version`、`bonus_rule_version`、`bonus_order_snapshot`、`bonus_order_item_snapshot`、`bonus_calculation_record`、`bonus_ledger_entry`、`bonus_account`、`bonus_operation_log` |
| 修改既有表 | 无 |
| 菜单与权限 11 条 | 顶级目录「分销奖金」、子目录「奖金配置」、3 个菜单、6 个按钮（`bonus:product-rule|exchange-rate|rule-version:query|create`） |
| 精度（BQ-06） | 金额 `DECIMAL(18,2)`、PV `DECIMAL(18,4)`、比例 `DECIMAL(6,4)`、汇率 `DECIMAL(18,6)` |
| 租户（BQ-11） | 所有表含 `tenant_id`，唯一索引以 `tenant_id` 为首列；代码不硬编码租户编号 |
| 唯一约束 | 快照一单一份；幂等键；同订单 + 同奖金类型 + 同受益人一条；增量佣金一单一条（生成列 `incremental_order_key`） |
| 执行状态 | **未在任何 MySQL 实例上执行**；等价结构只在 H2 上由单测验证 |

## 3. 测试命令与结果

环境：Temurin 17.0.17、Maven 3.9.11。所有命令在仓库根目录执行。

### 3.1 最终结果

| 命令 | 结果 |
| --- | --- |
| `mvn -B package -Dmaven.test.skip=true` | **已运行且通过**：32 个模块 BUILD SUCCESS，54.8 秒 |
| `mvn -q -pl yudao-module-bonus,yudao-module-member -am test -Dtest='cn.sailstack.module.bonus.**.*Test,cn.sailstack.module.member.**.*Test' -Dsurefire.failIfNoSpecifiedTests=false` | **已运行且通过**：bonus 46 通过 / 0 失败；member 59 通过 / 0 失败 / 1 跳过（仓库原有的禁用用例） |
| `mvn -B test -pl '!yudao-server,!yudao-module-ai1-springai' -Dmaven.test.failure.ignore=true` | **已运行，存在与奖金系统无关的既有失败**：共 1632 个用例，失败 100 个（system 9、pay 45、im 39、trade 4、product 3；bonus、member、promotion、framework 为 0） |
| 建表 / 菜单脚本在 MySQL 上执行 | **未运行**（需授权独立测试库） |
| `yudao-server`、`yudao-module-ai1-springai` 的测试 | **未运行** |

bonus 测试明细：`BonusLedgerConstraintTest` 12、`BonusCalculatorTest` 23、`BonusProductRuleServiceImplTest` 7、`BonusRateAndRuleVersionServiceImplTest` 4。

### 3.2 框架修复的对比验证

为确认 §5.1 的框架改动没有带来新失败，在修复前后各跑一次同一条全量命令：

| 模块 | 修复前失败 | 修复后失败 | 修复后新增失败 |
| --- | --- | --- | --- |
| system | 341 | 9 | 0 |
| pay | 187 | 45 | 0 |
| im | 39 | 39 | 0 |
| member | 37 | 0 | 0 |
| promotion | 26 | 0 | 0 |
| product | 19 | 3 | 0 |
| trade | 13 | 4 | 0 |
| bonus | 19 | 0 | 0 |
| 合计 | 681 | 100 | 0 |

修复后剩余 100 个失败的根因（按测试类）：

| 模块 / 测试类 | 失败数 | 根因 |
| --- | --- | --- |
| pay / `PayRefundServiceTest`、`PayTransferServiceTest`、`PayWalletServiceTest` | 21 + 16 + 8 | Mockito 环境下 `SpringUtils` / `UtilException` 拿不到 Spring 上下文；并发用例断言不符；Mock 环境缺 Mapper 语句 |
| im / `Im*MapperTest`、`ImStatisticsManagerMapperTest` | 30 + 9 | `CaseInsensitiveResultMap` 结果映射缺失（30）；`SpringUtils` 为空（9） |
| system / `AdminUser`、`MailLog`、`Permission`、`Tenant` ServiceImplTest | 2 + 1 + 2 + 3 | `SpringUtils.applicationContext` 为空 |
| system / `OAuth2OpenControllerTest` | 1 | 回调 URL 编码断言（期望未编码的 `=`） |
| trade / `TradeOrderUpdateServiceTest` | 3 | `SpringUtils` 为空 2；`No ConfigurableListableBeanFactory` 1 |
| trade / `BrokerageRecordServiceImplTest` | 1 | 全量运行时报错，单独重跑通过，疑似顺序相关 |
| product / `ProductSpuServiceImplTest` | 3 | `SpringUtils.applicationContext` 为空 |

### 3.3 过程中出现并已解决的失败

| 现象 | 原因 | 处理 |
| --- | --- | --- |
| member / bonus 所有插数据的用例报 `Sequence "XXX_SEQ" not found` | 仓库既有问题：H2 被归入序列主键 | 移除 H2（§5.1） |
| bonus 约束测试 12 个报错 `Constraint "uk_tenant_version" already exists` | H2 约束名在库内唯一 | H2 测试脚本中同名约束加表名前缀 |
| 只追加保护 3 个用例失败，更新未被拦截 | 全局懒加载下拦截器 Bean 未创建 | 注册 Bean 标注 `@Lazy(false)` |
| `assertThrows(ServiceException.class)` 失败 | 拦截器抛出的异常被 MyBatis 包装为 `MyBatisSystemException` | 测试沿 cause 链断言 |
| 审计日志读取报 `Cannot construct instance of LinkedHashMap` | H2 的 `json` 列把字符串多包一层引号 | H2 测试脚本中 JSON 列写 `varchar`（与仓库既有做法一致） |
| 配置服务 3 个断言「错误提示不匹配」 | `assertServiceException` 未传占位参数 | 补参数 |
| 计算器 2 个断言失败 | 我写的期望值有误（0.0167、0.0250 四舍五入均为 0.02、0.03） | 更正期望值，实现未改 |
| `mvn -pl yudao-module-bonus -am test`（无过滤）在 system 模块停止 | 上游既有失败导致 reactor 中止 | 改用 `-Dtest='cn.sailstack.module.bonus.**.*Test'` 过滤 |

## 4. 验收项对照

| 阶段 1 验收项 | 结果 | 证据 |
| --- | --- | --- |
| 数据模型支持同一团队分支多位老板 | 满足（设计层面） | 身份按会员个人记录（`bonus_member_identity` 以 `member_id` 唯一），无市场名额约束 |
| 历史订单不会因推荐关系或 PV 配置变化而改变 | 满足 | 快照与配置版本只追加（拦截器测试 + 唯一键测试） |
| 奖金流水不可被普通更新/删除覆盖 | 满足 | `BonusLedgerConstraintTest`：按主键更新、按条件更新、逻辑删除、物理删除均被拒绝 |
| 唯一约束能阻止重复奖金 | 在 H2 上满足 | 同上：重复快照、重复幂等键、第二笔增量奖均被拒绝 |
| 迁移可在本地/测试库执行并验证 | **未验证** | 脚本未在 MySQL 上执行 |

阶段 1 的 8 项任务中，「设计业务周、市场业绩和轮换快照」「设计风险案件、审批记录」只有设计文档，表推迟到阶段 4、6 再建（见 §5.2）。

## 5. 遗留风险与需留意事项

### 5.1 公共模块改动（需复核）

`IdTypeEnvironmentPostProcessor` 移除 `DbType.H2`：只在 H2（单元测试）下生效，生产 MySQL 不受影响。对比验证无新增失败（§3.2），但它超出了批准的改动清单，请复核后决定是否保留。

### 5.2 与原设计的偏差

- 阶段 1 建表 12 张而非 13 张：闭包表 `member_referral_path` 推迟到阶段 4（取决于 BQ-18 市场定义）。
- 只追加范围：账本流水、订单快照及明细快照、身份事件、三个配置版本表、操作日志共 8 张；计算记录需要状态流转，仅金额字段不可变。
- 推荐关系采用「一人一行 + 有效标记」，后台修正走审批并记录前后值。

### 5.3 未确认规则的实现口径

`BonusCalculator.resolveDirectRate` 按研发计划 §6.2 伪代码：第 1、2 名有效直推不校验推荐人是否已取得分销员身份（BQ-16 第 1 问未确认）。确认后如需校验，只改该方法。

### 5.4 其它风险

- **MySQL 上的脚本行为未验证**：生成列语法、JSON 列、唯一索引对 `NULL` 的处理都只在 H2 上验证过。
- **菜单脚本未执行**：权限标识只存在于脚本，后台尚无入口；前端页面不在阶段 1 范围。
- **并发新增配置**：两个请求同时给同一 SKU 新增规则可能算出相同版本号，由唯一索引拒绝后一条，调用方重试即可；未做重试封装。
- **仓库既有测试失败 100 个**：与本阶段无关，但会拖累后续阶段的回归判断。
- **未提交**：全部改动在工作区，未提交、未推送。

## 6. 下一阶段建议

1. 取得授权后在独立测试库执行 `script/sql/bonus/` 脚本（不得使用 dev 配置指向的 `qdp-pro`），跑通各文件头的验证方法。
2. 请业务回复阶段 2 的门禁项：BQ-02（有效直推序号的时点）、BQ-17（邀请码形态与补绑规则）、BQ-20（分销员资格的授予方式、有效直推无效标记的权限）。
3. 门禁关闭并经你确认后开始阶段 2：推荐关系绑定与防环、分销员登记、满 2 名有效直推自动晋升老板。
