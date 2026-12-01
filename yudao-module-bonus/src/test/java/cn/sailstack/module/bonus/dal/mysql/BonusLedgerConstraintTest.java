package cn.sailstack.module.bonus.dal.mysql;

import cn.sailstack.framework.common.exception.ServiceException;
import cn.sailstack.framework.test.core.ut.BaseDbUnitTest;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.identity.BonusIdentityEventDO;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusAccountDO;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusCalculationRecordDO;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusLedgerEntryDO;
import cn.sailstack.module.bonus.dal.dataobject.snapshot.BonusOrderItemSnapshotDO;
import cn.sailstack.module.bonus.dal.dataobject.snapshot.BonusOrderSnapshotDO;
import cn.sailstack.module.bonus.dal.mysql.config.BonusProductRuleVersionMapper;
import cn.sailstack.module.bonus.dal.mysql.identity.BonusIdentityEventMapper;
import cn.sailstack.module.bonus.dal.mysql.ledger.BonusAccountMapper;
import cn.sailstack.module.bonus.dal.mysql.ledger.BonusCalculationRecordMapper;
import cn.sailstack.module.bonus.dal.mysql.ledger.BonusLedgerEntryMapper;
import cn.sailstack.module.bonus.dal.mysql.snapshot.BonusOrderItemSnapshotMapper;
import cn.sailstack.module.bonus.dal.mysql.snapshot.BonusOrderSnapshotMapper;
import cn.sailstack.module.bonus.enums.BonusCalcStatusEnum;
import cn.sailstack.module.bonus.enums.BonusIdentityEventTypeEnum;
import cn.sailstack.module.bonus.enums.BonusLedgerEntryTypeEnum;
import cn.sailstack.module.bonus.enums.BonusSnapshotStatusEnum;
import cn.sailstack.module.bonus.enums.BonusTypeEnum;
import cn.sailstack.module.bonus.framework.mybatis.config.BonusMybatisConfiguration;
import com.baomidou.mybatisplus.core.conditions.update.LambdaUpdateWrapper;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.function.Executable;
import org.springframework.context.annotation.Import;
import org.springframework.dao.DuplicateKeyException;

import jakarta.annotation.Resource;
import java.math.BigDecimal;
import java.time.LocalDateTime;
import java.util.List;

import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.APPEND_ONLY_TABLE_FORBIDDEN;
import static org.junit.jupiter.api.Assertions.*;

/**
 * 奖金账务表的数据库约束测试：只追加保护与唯一键
 * <p>
 * 对应阶段 1 验收项「奖金流水不可被普通更新/删除覆盖」「唯一约束能阻止重复奖金」。
 *
 * @author sailstack
 */
@Import(BonusMybatisConfiguration.class)
public class BonusLedgerConstraintTest extends BaseDbUnitTest {

    @Resource
    private BonusLedgerEntryMapper ledgerEntryMapper;
    @Resource
    private BonusOrderSnapshotMapper orderSnapshotMapper;
    @Resource
    private BonusOrderItemSnapshotMapper orderItemSnapshotMapper;
    @Resource
    private BonusCalculationRecordMapper calculationRecordMapper;
    @Resource
    private BonusAccountMapper accountMapper;
    @Resource
    private BonusIdentityEventMapper identityEventMapper;
    @Resource
    private BonusProductRuleVersionMapper productRuleVersionMapper;

    private static final LocalDateTime PAY_TIME = LocalDateTime.of(2026, 12, 1, 10, 0, 0);
    private static final BigDecimal ONE = new BigDecimal("1.000000");

    // ========== 只追加保护 ==========

    @Test
    public void testLedgerEntry_updateAndDeleteForbidden() {
        BonusLedgerEntryDO entry = buildLedgerEntry(1L, "BL20261201001", "bonus:freeze:1001:1");
        ledgerEntryMapper.insert(entry);

        // 更新被拒绝，原流水保持不变
        ServiceException ex = assertAppendOnlyBlocked(() -> ledgerEntryMapper.updateById(
                new BonusLedgerEntryDO().setId(entry.getId()).setRemark("试图改写")));
        assertTrue(ex.getMessage().contains("bonus_ledger_entry"), ex.getMessage());
        // 按条件更新、删除（含逻辑删除）同样被拒绝
        assertAppendOnlyBlocked(() -> ledgerEntryMapper.deleteById(entry.getId()));
        assertAppendOnlyBlocked(() -> ledgerEntryMapper.update(
                new BonusLedgerEntryDO().setRemark("试图改写"),
                new LambdaUpdateWrapper<BonusLedgerEntryDO>().eq(BonusLedgerEntryDO::getId, entry.getId())));

        BonusLedgerEntryDO db = ledgerEntryMapper.selectById(entry.getId());
        assertEquals("原备注", db.getRemark());
        assertEquals(0, new BigDecimal("3000.00").compareTo(db.getFrozenDelta()));
    }

    @Test
    public void testOrderSnapshot_updateAndDeleteForbidden() {
        BonusOrderSnapshotDO snapshot = buildSnapshot(5001L);
        orderSnapshotMapper.insert(snapshot);
        BonusOrderItemSnapshotDO item = buildItemSnapshot(snapshot.getId(), 5001L, 90001L);
        orderItemSnapshotMapper.insert(item);

        assertAppendOnlyBlocked(() -> orderSnapshotMapper.updateById(
                new BonusOrderSnapshotDO().setId(snapshot.getId()).setOrderPv(new BigDecimal("99999"))));
        assertAppendOnlyBlocked(() -> orderItemSnapshotMapper.deleteById(item.getId()));
        assertEquals(0, new BigDecimal("10000.0000").compareTo(orderSnapshotMapper.selectById(snapshot.getId()).getOrderPv()));
    }

    @Test
    public void testConfigVersions_updateAndDeleteForbidden() {
        BonusProductRuleVersionDO rule = BonusProductRuleVersionDO.builder().spuId(1L).skuId(2L).version(1)
                .isGiftPackage(true).directEnabled(true).incrementalEnabled(true).marketEnabled(true)
                .unitPv(new BigDecimal("120")).effectiveTime(PAY_TIME).reason("首版").build();
        productRuleVersionMapper.insert(rule);

        assertAppendOnlyBlocked(() -> productRuleVersionMapper.updateById(
                new BonusProductRuleVersionDO().setId(rule.getId()).setUnitPv(new BigDecimal("999"))));
        assertAppendOnlyBlocked(() -> productRuleVersionMapper.deleteById(rule.getId()));
    }

    @Test
    public void testCalculationRecord_statusUpdateAllowed() {
        // 计算记录需要状态流转，不在只追加范围内
        BonusCalculationRecordDO record = buildCalculation(BonusTypeEnum.DIRECT, 1L, 1L, "bonus:10:1001:1");
        calculationRecordMapper.insert(record);

        calculationRecordMapper.updateById(new BonusCalculationRecordDO().setId(record.getId())
                .setStatus(BonusCalcStatusEnum.UNFROZEN.getStatus()));
        assertEquals(BonusCalcStatusEnum.UNFROZEN.getStatus(),
                calculationRecordMapper.selectById(record.getId()).getStatus());
    }

    // ========== 唯一键 ==========

    @Test
    public void testLedgerEntry_duplicateIdempotentKey_fail() {
        ledgerEntryMapper.insert(buildLedgerEntry(1L, "BL20261201001", "bonus:freeze:1001:1"));
        // 幂等键重复
        assertThrows(DuplicateKeyException.class,
                () -> ledgerEntryMapper.insert(buildLedgerEntry(1L, "BL20261201002", "bonus:freeze:1001:1")));
        // 流水号重复
        assertThrows(DuplicateKeyException.class,
                () -> ledgerEntryMapper.insert(buildLedgerEntry(2L, "BL20261201001", "bonus:freeze:1001:2")));
        assertEquals(1, ledgerEntryMapper.selectList().size());
    }

    @Test
    public void testOrderSnapshot_duplicateOrder_fail() {
        orderSnapshotMapper.insert(buildSnapshot(5001L));
        // 同一订单重复支付回调、对账补单：第二份快照被唯一索引拒绝
        assertThrows(DuplicateKeyException.class, () -> orderSnapshotMapper.insert(buildSnapshot(5001L)));
        assertNotNull(orderSnapshotMapper.selectByOrderId(5001L));
    }

    @Test
    public void testCalculationRecord_incrementalOnlyOneRowPerOrder() {
        // 第一笔增量佣金（受益老板 A）
        BonusCalculationRecordDO first = buildCalculation(BonusTypeEnum.INCREMENTAL, 1001L, 5001L, "bonus:20:5001:1001");
        calculationRecordMapper.insert(first);
        // 生成列：增量佣金的去重键 = 来源订单
        assertEquals(5001L, calculationRecordMapper.selectById(first.getId()).getIncrementalOrderKey());

        // 同一订单的第二笔增量佣金（即使换了受益人）被拒绝
        assertThrows(DuplicateKeyException.class, () -> calculationRecordMapper.insert(
                buildCalculation(BonusTypeEnum.INCREMENTAL, 1002L, 5001L, "bonus:20:5001:1002")));
    }

    @Test
    public void testCalculationRecord_directAndIncrementalIndependent() {
        // 同一订单的直推佣金与增量佣金互不影响：增量奖去重不取消独立直推奖
        calculationRecordMapper.insert(buildCalculation(BonusTypeEnum.DIRECT, 2001L, 5001L, "bonus:10:5001:2001"));
        calculationRecordMapper.insert(buildCalculation(BonusTypeEnum.INCREMENTAL, 1001L, 5001L, "bonus:20:5001:1001"));
        // 直推佣金的生成列为空，不占用增量去重键
        List<BonusCalculationRecordDO> records = calculationRecordMapper.selectListBySourceOrderId(5001L);
        assertEquals(2, records.size());
        assertTrue(records.stream().filter(r -> r.getBonusType().equals(BonusTypeEnum.DIRECT.getType()))
                .allMatch(r -> r.getIncrementalOrderKey() == null));

        // 同一订单、同一奖金类型、同一受益人只能有一条
        assertThrows(DuplicateKeyException.class, () -> calculationRecordMapper.insert(
                buildCalculation(BonusTypeEnum.DIRECT, 2001L, 5001L, "bonus:10:5001:2001#dup")));
    }

    @Test
    public void testCalculationRecord_peerBonusWithoutOrder_allowed() {
        // 平级奖励以结算周为口径、没有来源订单：两条来源订单为空的同类记录可以并存
        calculationRecordMapper.insert(buildCalculation(BonusTypeEnum.PEER, 1001L, null, "bonus:30:w1:1001:b1"));
        calculationRecordMapper.insert(buildCalculation(BonusTypeEnum.PEER, 1001L, null, "bonus:30:w1:1001:b2"));
        assertEquals(2, calculationRecordMapper.selectList().size());
    }

    @Test
    public void testAccount_duplicateMember_fail() {
        accountMapper.insert(BonusAccountDO.builder().memberId(1L).frozenAmount(BigDecimal.ZERO)
                .settleableAmount(BigDecimal.ZERO).paidAmount(BigDecimal.ZERO).receivableAmount(BigDecimal.ZERO)
                .version(0).build());
        assertThrows(DuplicateKeyException.class, () -> accountMapper.insert(
                BonusAccountDO.builder().memberId(1L).frozenAmount(BigDecimal.ZERO)
                        .settleableAmount(BigDecimal.ZERO).paidAmount(BigDecimal.ZERO).receivableAmount(BigDecimal.ZERO)
                        .version(0).build()));
    }

    @Test
    public void testIdentityEvent_duplicateIdempotentKey_fail() {
        identityEventMapper.insert(buildIdentityEvent(1L, "identity:1:20"));
        assertThrows(DuplicateKeyException.class, () -> identityEventMapper.insert(buildIdentityEvent(1L, "identity:1:20")));
    }

    @Test
    public void testProductRuleVersion_versionUniquePerSku() {
        productRuleVersionMapper.insert(buildProductRule(1L, 11L, 1));
        productRuleVersionMapper.insert(buildProductRule(1L, 11L, 2));
        productRuleVersionMapper.insert(buildProductRule(1L, 12L, 1));
        // 同一 SKU 版本号重复被拒绝
        assertThrows(DuplicateKeyException.class, () -> productRuleVersionMapper.insert(buildProductRule(1L, 11L, 2)));
        assertEquals(2, productRuleVersionMapper.selectMaxVersionBySkuId(11L));
        assertEquals(1, productRuleVersionMapper.selectMaxVersionBySkuId(12L));
        assertEquals(0, productRuleVersionMapper.selectMaxVersionBySkuId(99L));
    }

    /**
     * 断言操作被只追加保护拦截：异常在 MyBatis 执行器层被包装，需沿 cause 链找到业务异常
     */
    private static ServiceException assertAppendOnlyBlocked(Executable executable) {
        Throwable thrown = assertThrows(Throwable.class, executable);
        Throwable cause = thrown;
        while (cause != null && !(cause instanceof ServiceException)) {
            cause = cause.getCause();
        }
        assertNotNull(cause, "期望被只追加保护拦截，但异常链中没有 ServiceException：" + thrown);
        ServiceException serviceException = (ServiceException) cause;
        assertEquals(APPEND_ONLY_TABLE_FORBIDDEN.getCode(), serviceException.getCode());
        return serviceException;
    }

    // ========== 造数 ==========

    private BonusLedgerEntryDO buildLedgerEntry(Long memberId, String entryNo, String idempotentKey) {
        return BonusLedgerEntryDO.builder().entryNo(entryNo).memberId(memberId)
                .entryType(BonusLedgerEntryTypeEnum.FREEZE.getType()).bonusType(BonusTypeEnum.DIRECT.getType())
                .frozenDelta(new BigDecimal("3000.00")).settleableDelta(BigDecimal.ZERO).paidDelta(BigDecimal.ZERO)
                .receivableDelta(BigDecimal.ZERO).frozenAfter(new BigDecimal("3000.00")).settleableAfter(BigDecimal.ZERO)
                .paidAfter(BigDecimal.ZERO).receivableAfter(BigDecimal.ZERO).sourceOrderId(1001L)
                .occurredTime(PAY_TIME).idempotentKey(idempotentKey).remark("原备注").build();
    }

    private BonusOrderSnapshotDO buildSnapshot(Long orderId) {
        return BonusOrderSnapshotDO.builder().orderId(orderId).buyerId(1L).referrerId(2L).buyerDirectSeq(1)
                .referrerIdentity(10).orderPv(new BigDecimal("10000.0000")).directPv(new BigDecimal("10000.0000"))
                .incrementalPv(new BigDecimal("10000.0000")).exchangeRate(ONE).payTime(PAY_TIME).payPrice(1000000)
                .snapshotStatus(BonusSnapshotStatusEnum.COMPLETE.getStatus()).isShadow(false).build();
    }

    private BonusOrderItemSnapshotDO buildItemSnapshot(Long snapshotId, Long orderId, Long orderItemId) {
        return BonusOrderItemSnapshotDO.builder().snapshotId(snapshotId).orderId(orderId).orderItemId(orderItemId)
                .spuId(1L).skuId(11L).count(2).unitPv(new BigDecimal("120.0000")).itemPv(new BigDecimal("240.0000"))
                .directEnabled(true).incrementalEnabled(true).productRuleVersionId(1L).build();
    }

    private BonusCalculationRecordDO buildCalculation(BonusTypeEnum type, Long beneficiaryId, Long orderId,
                                                       String idempotentKey) {
        return BonusCalculationRecordDO.builder().bonusType(type.getType()).beneficiaryId(beneficiaryId)
                .sourceMemberId(1L).sourceOrderId(orderId).basePv(new BigDecimal("10000.0000"))
                .rate(new BigDecimal("0.3000")).exchangeRate(ONE).bonusPv(new BigDecimal("3000.0000"))
                .amount(new BigDecimal("3000.00")).status(BonusCalcStatusEnum.FROZEN.getStatus())
                .idempotentKey(idempotentKey).calcTime(PAY_TIME).isShadow(false).version(0).build();
    }

    private BonusIdentityEventDO buildIdentityEvent(Long memberId, String idempotentKey) {
        return BonusIdentityEventDO.builder().memberId(memberId)
                .eventType(BonusIdentityEventTypeEnum.BOSS_PROMOTED.getType()).effectiveTime(PAY_TIME).source(0)
                .idempotentKey(idempotentKey).reason("满 2 名有效直推").build();
    }

    private BonusProductRuleVersionDO buildProductRule(Long spuId, Long skuId, Integer version) {
        return BonusProductRuleVersionDO.builder().spuId(spuId).skuId(skuId).version(version).isGiftPackage(false)
                .directEnabled(false).incrementalEnabled(false).marketEnabled(false)
                .unitPv(new BigDecimal("10.0000")).effectiveTime(PAY_TIME).reason("测试").build();
    }

}
