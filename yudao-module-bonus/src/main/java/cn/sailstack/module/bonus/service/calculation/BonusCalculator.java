package cn.sailstack.module.bonus.service.calculation;

import cn.sailstack.module.bonus.enums.BonusTypeEnum;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.time.LocalDateTime;
import java.util.Collection;
import java.util.Objects;

import static cn.sailstack.framework.common.exception.util.ServiceExceptionUtils.exception;
import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.AMOUNT_SCALE_INVALID;

/**
 * 奖金计算器：与存储无关的纯计算，全部返回新的 BigDecimal，不修改入参
 * <p>
 * 精度与舍入规则（BQ-06 已确认，见 docs/architecture-proposal.md §4.11）：
 * <ul>
 *     <li>PV 保留 4 位小数，人民币保留 2 位，比例 4 位，换算率 6 位；全程 BigDecimal，不使用 double / float</li>
 *     <li>单笔奖金的人民币金额在最后一步一次性舍入：HALF_UP(基数 PV × 比例 × 换算率, 2)，不在中间步骤二次舍入</li>
 *     <li>平级奖励、帮扶奖金池：HALF_UP(基数金额 × 比例, 2)</li>
 *     <li>帮扶奖单人金额：DOWN(奖金池 ÷ N, 2)，差额不发放、不结转</li>
 *     <li>每笔奖金记录独立舍入，不做汇总后舍入</li>
 * </ul>
 *
 * @author sailstack
 */
public final class BonusCalculator {

    /** PV 保留的小数位数 */
    public static final int PV_SCALE = 4;

    /** 人民币金额保留的小数位数 */
    public static final int AMOUNT_SCALE = 2;

    /** 比例保留的小数位数 */
    public static final int RATE_SCALE = 4;

    private static final BigDecimal ZERO = BigDecimal.ZERO;

    private BonusCalculator() {
    }

    // ========== PV ==========

    /**
     * 计算明细 PV：数量 × 单品 PV
     *
     * @param count  购买数量，不能为负
     * @param unitPv 单品 PV，不能为负
     * @return 明细 PV，保留 4 位小数
     */
    public static BigDecimal calcItemPv(int count, BigDecimal unitPv) {
        if (count < 0) {
            throw new IllegalArgumentException("购买数量不能为负：" + count);
        }
        requireNonNegative(unitPv, "单品 PV");
        return unitPv.multiply(BigDecimal.valueOf(count)).setScale(PV_SCALE, RoundingMode.HALF_UP);
    }

    /**
     * 合计 PV
     *
     * @param pvs 各明细 PV；为空时返回 0
     * @return 合计 PV，保留 4 位小数
     */
    public static BigDecimal sumPv(Collection<BigDecimal> pvs) {
        if (pvs == null || pvs.isEmpty()) {
            return ZERO.setScale(PV_SCALE, RoundingMode.HALF_UP);
        }
        BigDecimal sum = ZERO;
        for (BigDecimal pv : pvs) {
            requireNonNegative(pv, "明细 PV");
            sum = sum.add(pv);
        }
        return sum.setScale(PV_SCALE, RoundingMode.HALF_UP);
    }

    // ========== 单笔奖金 ==========

    /**
     * 计算奖金 PV（仅用于记录与展示）：HALF_UP(基数 PV × 比例, 4)
     *
     * @param basePv 计奖基数 PV
     * @param rate   比例，取值 [0, 1]
     * @return 奖金 PV，保留 4 位小数
     */
    public static BigDecimal calcBonusPv(BigDecimal basePv, BigDecimal rate) {
        return requireNonNegative(basePv, "计奖基数 PV").multiply(requireRate(rate))
                .setScale(PV_SCALE, RoundingMode.HALF_UP);
    }

    /**
     * 计算单笔奖金的人民币金额：HALF_UP(基数 PV × 比例 × 锁定换算率, 2)
     * <p>
     * 最后一步一次性舍入，不先把奖金 PV 舍入再折算，避免二次舍入产生分差。
     *
     * @param basePv       计奖基数 PV
     * @param rate         比例，取值 [0, 1]
     * @param exchangeRate 支付时锁定的 PV 兑人民币换算率，不能为负
     * @return 人民币金额（元），保留 2 位小数
     */
    public static BigDecimal calcAmount(BigDecimal basePv, BigDecimal rate, BigDecimal exchangeRate) {
        return requireNonNegative(basePv, "计奖基数 PV").multiply(requireRate(rate))
                .multiply(requireNonNegative(exchangeRate, "换算率"))
                .setScale(AMOUNT_SCALE, RoundingMode.HALF_UP);
    }

    // ========== 派生奖金 ==========

    /**
     * 计算按比例派生的奖金金额（平级奖励、帮扶奖金池）：HALF_UP(基数金额 × 比例, 2)
     *
     * @param baseAmount 基数金额（已按 2 位舍入的可结算金额），不能为负
     * @param rate       比例，取值 [0, 1]
     * @return 派生金额（元），保留 2 位小数
     */
    public static BigDecimal calcDerivedAmount(BigDecimal baseAmount, BigDecimal rate) {
        return requireNonNegative(baseAmount, "基数金额").multiply(requireRate(rate))
                .setScale(AMOUNT_SCALE, RoundingMode.HALF_UP);
    }

    /**
     * 计算帮扶奖单人金额：DOWN(奖金池 ÷ N, 2)
     * <p>
     * 向下取整是为保证「余数不分配」：若四舍五入，N 人合计可能超过奖金池。
     *
     * @param pool  奖金池金额，不能为负
     * @param count 符合条件的直推老板人数，必须大于 0
     * @return 单人金额（元），保留 2 位小数
     */
    public static BigDecimal splitSupportPool(BigDecimal pool, int count) {
        if (count <= 0) {
            throw new IllegalArgumentException("分配人数必须大于 0：" + count);
        }
        return requireNonNegative(pool, "奖金池").divide(BigDecimal.valueOf(count), AMOUNT_SCALE, RoundingMode.DOWN);
    }

    /**
     * 计算帮扶奖未分配的余数：奖金池 − N × 单人金额，恒大于等于 0
     *
     * @param pool  奖金池金额
     * @param count 分配人数，必须大于 0
     * @return 余数（元），保留 2 位小数
     */
    public static BigDecimal calcSupportRemainder(BigDecimal pool, int count) {
        return requireNonNegative(pool, "奖金池").subtract(splitSupportPool(pool, count)
                .multiply(BigDecimal.valueOf(count))).setScale(AMOUNT_SCALE, RoundingMode.HALF_UP);
    }

    // ========== 单位换算 ==========

    /**
     * 把人民币金额（元）转换为分；金额最多 2 位小数，否则说明舍入规则被绕过
     *
     * @param amount 人民币金额（元），不能为负
     * @return 分
     */
    public static long toFen(BigDecimal amount) {
        BigDecimal value = requireNonNegative(amount, "金额");
        if (value.stripTrailingZeros().scale() > AMOUNT_SCALE) {
            throw exception(AMOUNT_SCALE_INVALID, value.toPlainString());
        }
        return value.movePointRight(2).longValueExact();
    }

    // ========== 计奖规则 ==========

    /**
     * 选择直推佣金比例
     * <p>
     * 推荐人本人第 1、2 名有效直推：第一档比例（V1.7 为 30%）；
     * 推荐人已晋升老板（第三市场拓展状态）后第 3 名及以后：第二档比例（V1.7 为 55%）；
     * 其它情况（未晋升老板时第 3 名及以后）不计奖。
     * 序号与身份均取支付时快照，晋升不回溯调整已支付订单。
     * <p>
     * 说明：按研发计划 §6.2 伪代码，第 1、2 名不校验推荐人是否已取得分销员身份；该点列于 BQ-16 待业务确认，
     * 确认后如需校验，在本方法增加身份参数。
     *
     * @param buyerSeq      购买会员在其推荐人有效直推中的序号，从 1 开始；无有效序号为 null
     * @param promoterIsBoss 支付时推荐人是否已晋升老板
     * @param firstRate     第一档比例
     * @param bossRate      第二档比例
     * @return 适用比例；不满足计奖条件时返回 null
     */
    public static BigDecimal resolveDirectRate(Integer buyerSeq, boolean promoterIsBoss,
                                               BigDecimal firstRate, BigDecimal bossRate) {
        if (buyerSeq == null || buyerSeq < 1) {
            return null;
        }
        if (buyerSeq <= 2) {
            return requireRate(firstRate);
        }
        return promoterIsBoss ? requireRate(bossRate) : null;
    }

    /**
     * 判断一笔订单是否落入某老板的增量奖计奖范围（V1.7 已确认的归属边界）
     * <p>
     * 受益人必须是购买会员的上上级，且同时满足：
     * ① 购买会员是其直接推荐人的前两名有效直推；
     * ② 该老板在支付时已晋升（资格生效时间不晚于支付时间）；
     * ③ 订单存在参与增量奖的商品明细。
     * 不沿推荐树向上遍历给所有老板发奖；上上级的上级拿不到该订单。
     *
     * @param buyerInFirstTwo      购买会员是否为其直接推荐人的前两名有效直推（支付时快照）
     * @param beneficiaryBossTime  受益老板晋升时间；未晋升为 null
     * @param payTime              订单支付时间
     * @param hasIncrementalItem   订单是否存在参与增量奖的商品明细
     * @return 是否计入该老板的增量奖
     */
    public static boolean isIncrementalEligible(boolean buyerInFirstTwo, LocalDateTime beneficiaryBossTime,
                                                LocalDateTime payTime, boolean hasIncrementalItem) {
        if (!buyerInFirstTwo || !hasIncrementalItem || beneficiaryBossTime == null) {
            return false;
        }
        Objects.requireNonNull(payTime, "支付时间不能为空");
        // 资格生效前已支付的订单不追溯计提
        return !beneficiaryBossTime.isAfter(payTime);
    }

    /**
     * 判断奖金类型是否享有订单级「一单一条」的唯一约束
     *
     * @param bonusType 奖金类型
     * @return 是否增量佣金
     */
    public static boolean isOrderUniqueType(Integer bonusType) {
        return BonusTypeEnum.isIncremental(bonusType);
    }

    // ========== 参数校验 ==========

    private static BigDecimal requireRate(BigDecimal rate) {
        BigDecimal value = requireNonNegative(rate, "比例");
        if (value.compareTo(BigDecimal.ONE) > 0) {
            throw new IllegalArgumentException("比例不能大于 1：" + rate);
        }
        return value;
    }

    private static BigDecimal requireNonNegative(BigDecimal value, String name) {
        Objects.requireNonNull(value, name + "不能为空");
        if (value.signum() < 0) {
            throw new IllegalArgumentException(name + "不能为负：" + value);
        }
        return value;
    }

}
