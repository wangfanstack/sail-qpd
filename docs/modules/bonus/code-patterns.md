# bonus 模块 - 代码模式

> 模块内新增代码时照此编写；通用规范见 `skills/design/coding-standards.md`。异常码前缀 `1_020`，权限前缀 `bonus:`，URL 前缀 `/bonus/`。

## 1. 只追加表的写入保护

账务类表的 Mapper 不提供任何 update / delete 方法；同时 `BonusAppendOnlyInnerInterceptor` 挂在 MyBatis-Plus 的更新钩子上兜底：

```java
// framework/mybatis/core/BonusAppendOnlyInnerInterceptor.java
@Override
public boolean willDoUpdate(Executor executor, MappedStatement ms, Object parameter) {
    SqlCommandType commandType = ms.getSqlCommandType();
    if (commandType != SqlCommandType.UPDATE && commandType != SqlCommandType.DELETE) {
        return true;
    }
    String namespace = ms.getId().substring(0, ms.getId().lastIndexOf('.')); // XxxMapper 的类名
    String tableName = APPEND_ONLY_MAPPERS.get(namespace);
    if (tableName != null) {
        throw exception(APPEND_ONLY_TABLE_FORBIDDEN, tableName);
    }
    return true;
}
```

- 注册：`BonusMybatisConfiguration` 把它加入全局 `MybatisPlusInterceptor`；Bean 标注 `@Lazy(false)`，否则在全局懒加载（单元测试）下不会被创建。
- 受保护的表新增时，必须同步加入 `APPEND_ONLY_MAPPERS`。
- 异常在 MyBatis 执行器层被包装为 `MyBatisSystemException`，单测沿 cause 链取 `ServiceException`（见 `BonusLedgerConstraintTest#assertAppendOnlyBlocked`）。
- 需要状态流转的表（如 `bonus_calculation_record`）不要放进保护名单；金额字段不可变由业务层保证，状态变更只走带原状态条件的 CAS 方法。

## 2. 版本化配置的写法

```java
// service/config/BonusExchangeRateServiceImpl.java
@Transactional(rollbackFor = Exception.class)
public Long createExchangeRate(BonusExchangeRateCreateReqVO createReqVO) {
    Integer version = exchangeRateVersionMapper.selectMaxVersion() + 1; // 版本号 = 最大版本 + 1
    BonusExchangeRateVersionDO exchangeRate = BonusConfigConvert.INSTANCE.convert(createReqVO).setVersion(version);
    exchangeRateVersionMapper.insert(exchangeRate);
    operationLogService.createOperationLog(BonusOperationLogDO.builder() // 审计与业务同事务
            .action(ACTION_CREATE).bizType(BIZ_TYPE_EXCHANGE_RATE).bizId(exchangeRate.getId())
            .afterValue(JsonUtils.parseMap(JsonUtils.toJsonString(exchangeRate)))
            .reason(createReqVO.getReason()).build());
    return exchangeRate.getId();
}
```

- 没有更新与删除接口；需要调整就新增一个版本。
- 并发新增同一 SKU 的规则时可能算出相同版本号，由唯一索引 `uk_tenant_sku_version` 拒绝后一条，调用方重试即可。
- 跨模块数据只通过 `api` 门面读取（`ProductSpuApi` / `ProductSkuApi`），单测用 `@MockitoBean` 打桩。

## 3. 账务唯一键

```sql
-- 一单一类型一受益人；source_order_id 为 NULL 的派生奖金不参与唯一性
UNIQUE KEY `uk_tenant_order_type_beneficiary` (`tenant_id`, `source_order_id`, `bonus_type`, `beneficiary_id`),
-- 增量佣金一单一条：生成列，仅 bonus_type = 20 时等于 source_order_id
`incremental_order_key` BIGINT GENERATED ALWAYS AS (CASE WHEN `bonus_type` = 20 THEN `source_order_id` ELSE NULL END) STORED,
UNIQUE KEY `uk_tenant_incremental_order_key` (`tenant_id`, `incremental_order_key`),
```

- MySQL 没有部分唯一索引，用「可空生成列 + 唯一索引」表达「仅某类型生效」；`NULL` 在唯一索引中互不相等。
- DO 中该列声明 `@TableField(insertStrategy = FieldStrategy.NEVER, updateStrategy = FieldStrategy.NEVER)`，应用层不写。
- 只追加表的唯一键**不含 `deleted`**；可变状态表（身份、账户、推荐关系）按规范包含。

## 4. 金额计算

只用 `BonusCalculator` 的静态方法，返回值一律是新的 `BigDecimal`：

| 场景 | 方法 | 规则 |
| --- | --- | --- |
| 明细 PV | `calcItemPv(count, unitPv)` | 数量 × 单品 PV，HALF_UP 4 位 |
| PV 合计 | `sumPv(pvs)` | 4 位 |
| 奖金 PV（记录用） | `calcBonusPv(basePv, rate)` | HALF_UP 4 位 |
| 单笔人民币 | `calcAmount(basePv, rate, exchangeRate)` | HALF_UP(基数 × 比例 × 汇率, 2)，最后一步一次性舍入 |
| 平级 / 帮扶池 | `calcDerivedAmount(baseAmount, rate)` | HALF_UP 2 位 |
| 帮扶单人 | `splitSupportPool(pool, n)` | DOWN 2 位，余数不分配 |
| 转分 | `toFen(amount)` | 超过 2 位小数直接报错 |
| 直推比例 | `resolveDirectRate(seq, promoterIsBoss, firstRate, bossRate)` | 1、2 名 → 第一档；3 名起且已晋升 → 第二档；否则 null |

不使用 `double` / `float` 参与记账计算。

## 5. 测试写法

- 纯计算用 JUnit（`BonusCalculatorTest`）；涉及数据库的继承 `BaseDbUnitTest`，并 `@Import(BonusMybatisConfiguration.class)` 让只追加保护生效。
- 唯一键冲突断言 `DuplicateKeyException`；带占位符的业务异常用 `assertServiceException(executable, ERROR_CODE, args...)`。
- H2 测试建表 `src/test/resources/sql/create_tables.sql` 需与 MySQL 脚本同步维护，差异见 [pitfalls.md](pitfalls.md) §1。

## 6. 异常处理

错误码定义在 `enums/ErrorCodeConstants.java`，经 `ServiceExceptionUtils.exception(ERROR_CODE, args)` 抛出。段位：账务保护 `1_020_000_xxx`、商品奖金规则 `1_020_001_xxx`、PV 换算率 `1_020_002_xxx`、奖金规则版本 `1_020_003_xxx`；身份、快照、计算与账本、业务周、结算、风控从 `1_020_010_xxx` 起按域分配。
