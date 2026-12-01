package cn.sailstack.module.bonus.service.calculation;

import cn.sailstack.framework.common.exception.ServiceException;
import org.junit.jupiter.api.Test;

import java.math.BigDecimal;
import java.time.LocalDateTime;
import java.util.Collections;
import java.util.List;

import static org.junit.jupiter.api.Assertions.*;

/**
 * {@link BonusCalculator} 的单元测试：精度与舍入边界、计奖规则
 * <p>
 * 覆盖需求文档 AT-04 / AT-05 / AT-06 / AT-11 / AT-12 / AT-21 的算术口径，以及 BQ-06 确认的舍入规则。
 *
 * @author sailstack
 */
public class BonusCalculatorTest {

    private static final BigDecimal RATE_30 = new BigDecimal("0.3000");
    private static final BigDecimal RATE_55 = new BigDecimal("0.5500");
    private static final BigDecimal RATE_25 = new BigDecimal("0.2500");
    private static final BigDecimal RATE_40 = new BigDecimal("0.4000");
    private static final BigDecimal RATE_20 = new BigDecimal("0.2000");
    private static final BigDecimal RATE_1 = new BigDecimal("1.000000");

    private static void assertDecimal(String expected, BigDecimal actual) {
        assertNotNull(actual);
        assertTrue(new BigDecimal(expected).compareTo(actual) == 0,
                "期望 " + expected + "，实际 " + (actual == null ? "null" : actual.toPlainString()));
    }

    // ========== PV ==========

    @Test
    public void testCalcItemPv_at21() {
        // AT-21：商品配置单品 PV=120，购买数量 2 → 明细 PV=240
        assertDecimal("240.0000", BonusCalculator.calcItemPv(2, new BigDecimal("120")));
        assertEquals(4, BonusCalculator.calcItemPv(2, new BigDecimal("120")).scale());
    }

    @Test
    public void testCalcItemPv_fractionAndZero() {
        assertDecimal("0.9999", BonusCalculator.calcItemPv(3, new BigDecimal("0.3333")));
        assertDecimal("0.0000", BonusCalculator.calcItemPv(0, new BigDecimal("99.9999")));
        assertDecimal("0.0001", BonusCalculator.calcItemPv(2, new BigDecimal("0.00005"))); // 乘积超 4 位时按 HALF_UP 保留 4 位
    }

    @Test
    public void testSumPv() {
        assertDecimal("0.0000", BonusCalculator.sumPv(Collections.emptyList()));
        assertDecimal("0.0000", BonusCalculator.sumPv(null));
        assertDecimal("906.6667", BonusCalculator.sumPv(List.of(new BigDecimal("240.0000"), new BigDecimal("666.6667"))));
    }

    @Test
    public void testCalcItemPv_negative_fail() {
        assertThrows(IllegalArgumentException.class, () -> BonusCalculator.calcItemPv(-1, BigDecimal.ONE));
        assertThrows(IllegalArgumentException.class, () -> BonusCalculator.calcItemPv(1, new BigDecimal("-0.0001")));
        assertThrows(NullPointerException.class, () -> BonusCalculator.calcItemPv(1, null));
    }

    // ========== 单笔奖金 ==========

    @Test
    public void testCalcAmount_directBonus_at04_at05() {
        // AT-04：订单 PV=10,000，推荐人支付时为分销员 → 30% → 3,000 元
        assertDecimal("3000.0000", BonusCalculator.calcBonusPv(new BigDecimal("10000.0000"), RATE_30));
        assertDecimal("3000.00", BonusCalculator.calcAmount(new BigDecimal("10000.0000"), RATE_30, RATE_1));
        // AT-05：推荐人已晋升老板，第 3 名有效直推 → 55% → 5,500 元
        assertDecimal("5500.00", BonusCalculator.calcAmount(new BigDecimal("10000.0000"), RATE_55, RATE_1));
    }

    @Test
    public void testCalcAmount_incrementalBonus_at06() {
        // AT-06：8,000 PV × 25% = 2,000 PV，按 1 PV = 1 元 → 2,000 元
        assertDecimal("2000.0000", BonusCalculator.calcBonusPv(new BigDecimal("8000.0000"), RATE_25));
        assertDecimal("2000.00", BonusCalculator.calcAmount(new BigDecimal("8000.0000"), RATE_25, RATE_1));
    }

    @Test
    public void testCalcAmount_nonOneExchangeRate() {
        // 换算率可配置并版本化：1,000 PV × 30% × 1.234567 = 370.3701 → 370.37
        assertDecimal("370.37", BonusCalculator.calcAmount(new BigDecimal("1000.0000"), RATE_30,
                new BigDecimal("1.234567")));
    }

    @Test
    public void testCalcAmount_singleStepRounding() {
        // 300.045 PV × 33.33% = 100.00499850：金额最后一步一次性舍入为 100.00。
        // 若先把奖金 PV 舍入为 100.0050 再折算，会得到 100.01 —— 本用例锁定「不二次舍入」。
        BigDecimal base = new BigDecimal("300.0450");
        BigDecimal rate = new BigDecimal("0.3333");
        assertDecimal("100.0050", BonusCalculator.calcBonusPv(base, rate));
        assertDecimal("100.00", BonusCalculator.calcAmount(base, rate, RATE_1));
    }

    @Test
    public void testCalcAmount_halfUpRounding() {
        // 四舍五入：第三位小数为 5 进位
        assertDecimal("0.02", BonusCalculator.calcAmount(new BigDecimal("0.0167"), BigDecimal.ONE, RATE_1)); // 0.0167 → 0.02
        assertDecimal("0.03", BonusCalculator.calcAmount(new BigDecimal("0.0250"), BigDecimal.ONE, RATE_1)); // 恰好一半：进位
        assertDecimal("0.02", BonusCalculator.calcAmount(new BigDecimal("0.0249"), BigDecimal.ONE, RATE_1)); // 0.0249 → 0.02
        assertDecimal("0.03", BonusCalculator.calcAmount(new BigDecimal("0.0251"), BigDecimal.ONE, RATE_1));
    }

    @Test
    public void testCalcAmount_invalidRate_fail() {
        assertThrows(IllegalArgumentException.class,
                () -> BonusCalculator.calcAmount(BigDecimal.ONE, new BigDecimal("1.0001"), RATE_1));
        assertThrows(IllegalArgumentException.class,
                () -> BonusCalculator.calcAmount(BigDecimal.ONE, new BigDecimal("-0.1"), RATE_1));
        assertThrows(IllegalArgumentException.class,
                () -> BonusCalculator.calcAmount(BigDecimal.ONE, RATE_30, new BigDecimal("-1")));
    }

    // ========== 派生奖金 ==========

    @Test
    public void testCalcDerivedAmount_peer_atExample() {
        // 需求 §6 示例：B 当周推广佣金 1,200 元、增量佣金 800 元 → A 平级奖励 (1,200 + 800) × 40% = 800 元
        assertDecimal("800.00", BonusCalculator.calcDerivedAmount(new BigDecimal("2000.00"), RATE_40));
    }

    @Test
    public void testCalcDerivedAmount_supportPool() {
        // A 当周其他可结算奖金基数 10,000 元 → 帮扶奖金池 2,000 元
        assertDecimal("2000.00", BonusCalculator.calcDerivedAmount(new BigDecimal("10000.00"), RATE_20));
    }

    @Test
    public void testCalcDerivedAmount_halfUp() {
        assertDecimal("493.82", BonusCalculator.calcDerivedAmount(new BigDecimal("1234.56"), RATE_40)); // 493.824
        assertDecimal("493.84", BonusCalculator.calcDerivedAmount(new BigDecimal("1234.59"), RATE_40)); // 493.836
    }

    @Test
    public void testSplitSupportPool_at11_at12() {
        // 奖金池 2,000 元
        BigDecimal pool = new BigDecimal("2000.00");
        // AT-11：仅 B 成为老板 → B 获得 2,000 元
        assertDecimal("2000.00", BonusCalculator.splitSupportPool(pool, 1));
        assertDecimal("0.00", BonusCalculator.calcSupportRemainder(pool, 1));
        // AT-12：B、C 均成为老板 → 各 1,000 元
        assertDecimal("1000.00", BonusCalculator.splitSupportPool(pool, 2));
        assertDecimal("0.00", BonusCalculator.calcSupportRemainder(pool, 2));
        // 4 人 → 各 500 元
        assertDecimal("500.00", BonusCalculator.splitSupportPool(pool, 4));
    }

    @Test
    public void testSplitSupportPool_remainderNotDistributed() {
        // 3 人：向下取整为每人 666.66（四舍五入会得到 666.67，合计 2,000.01 超出奖金池）；余数 0.02 不发放
        BigDecimal pool = new BigDecimal("2000.00");
        BigDecimal per = BonusCalculator.splitSupportPool(pool, 3);
        assertDecimal("666.66", per);
        assertDecimal("0.02", BonusCalculator.calcSupportRemainder(pool, 3));
        assertTrue(per.multiply(BigDecimal.valueOf(3)).compareTo(pool) <= 0);
        assertTrue(BonusCalculator.calcSupportRemainder(pool, 3).signum() >= 0);
    }

    @Test
    public void testSplitSupportPool_zeroCount_fail() {
        assertThrows(IllegalArgumentException.class,
                () -> BonusCalculator.splitSupportPool(new BigDecimal("2000.00"), 0));
    }

    @Test
    public void testSplitSupportPool_emptyPool() {
        assertDecimal("0.00", BonusCalculator.splitSupportPool(BigDecimal.ZERO, 3));
        assertDecimal("0.00", BonusCalculator.calcSupportRemainder(BigDecimal.ZERO, 3));
    }

    // ========== 单位换算 ==========

    @Test
    public void testToFen() {
        assertEquals(7200L, BonusCalculator.toFen(new BigDecimal("72.00")));
        assertEquals(66666L, BonusCalculator.toFen(new BigDecimal("666.66")));
        assertEquals(123L, BonusCalculator.toFen(new BigDecimal("1.230"))); // 末尾的 0 不影响
        assertEquals(0L, BonusCalculator.toFen(BigDecimal.ZERO));
    }

    @Test
    public void testToFen_moreThanTwoDecimals_fail() {
        assertThrows(ServiceException.class, () -> BonusCalculator.toFen(new BigDecimal("0.005")));
        assertThrows(ServiceException.class, () -> BonusCalculator.toFen(new BigDecimal("100.0050")));
    }

    @Test
    public void testToFen_negative_fail() {
        assertThrows(IllegalArgumentException.class, () -> BonusCalculator.toFen(new BigDecimal("-0.01")));
    }

    // ========== 计奖规则 ==========

    @Test
    public void testResolveDirectRate() {
        // 第 1、2 名有效直推：30%
        assertEquals(RATE_30, BonusCalculator.resolveDirectRate(1, false, RATE_30, RATE_55));
        assertEquals(RATE_30, BonusCalculator.resolveDirectRate(2, false, RATE_30, RATE_55));
        assertEquals(RATE_30, BonusCalculator.resolveDirectRate(2, true, RATE_30, RATE_55));
        // 晋升老板后第 3 名及以后：55%
        assertEquals(RATE_55, BonusCalculator.resolveDirectRate(3, true, RATE_30, RATE_55));
        assertEquals(RATE_55, BonusCalculator.resolveDirectRate(10, true, RATE_30, RATE_55));
        // 未晋升老板时第 3 名及以后：不计奖
        assertNull(BonusCalculator.resolveDirectRate(3, false, RATE_30, RATE_55));
        // 无有效序号：不计奖
        assertNull(BonusCalculator.resolveDirectRate(null, true, RATE_30, RATE_55));
        assertNull(BonusCalculator.resolveDirectRate(0, true, RATE_30, RATE_55));
    }

    @Test
    public void testIsIncrementalEligible() {
        LocalDateTime payTime = LocalDateTime.of(2026, 12, 1, 12, 0, 0);
        LocalDateTime bossTime = LocalDateTime.of(2026, 11, 1, 0, 0, 0);
        // 三个条件同时满足才计奖
        assertTrue(BonusCalculator.isIncrementalEligible(true, bossTime, payTime, true));
        // 资格生效前已支付的订单不追溯计提
        assertFalse(BonusCalculator.isIncrementalEligible(true, payTime.plusSeconds(1), payTime, true));
        // 资格生效时点恰好等于支付时间：计入
        assertTrue(BonusCalculator.isIncrementalEligible(true, payTime, payTime, true));
        // 未晋升老板
        assertFalse(BonusCalculator.isIncrementalEligible(true, null, payTime, true));
        // 购买会员不在其直接推荐人的前两名有效直推内（上上级不得越级获取）
        assertFalse(BonusCalculator.isIncrementalEligible(false, bossTime, payTime, true));
        // 商品未启用增量奖
        assertFalse(BonusCalculator.isIncrementalEligible(true, bossTime, payTime, false));
    }

    @Test
    public void testIsIncrementalEligible_nullPayTime_fail() {
        assertThrows(NullPointerException.class,
                () -> BonusCalculator.isIncrementalEligible(true, LocalDateTime.now(), null, true));
    }

}
