package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 账本流水类型
 * <p>
 * 流水只追加。各类型对四个余额桶（冻结 / 可结算 / 已发放 / 待追回）的影响：
 * <ul>
 *     <li>冻结：冻结 +x</li>
 *     <li>解冻：冻结 −x，可结算 +x</li>
 *     <li>结算发放：可结算 −x，已发放 +x</li>
 *     <li>冲正-冻结：冻结 −x（来源订单奖金仍在冻结中被审批冲正）</li>
 *     <li>冲正-可结算：可结算 −x（已解冻未发放）</li>
 *     <li>冲正-已发放：已发放 −x，待追回 +x（不自动从银行卡扣款）</li>
 *     <li>人工调整：按审批结果，记录带符号增减</li>
 *     <li>追回抵扣：待追回 −x，可结算 −y（优先从未来可结算奖金抵扣）</li>
 * </ul>
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusLedgerEntryTypeEnum implements ArrayValuable<Integer> {

    FREEZE(10, "冻结"),
    UNFREEZE(20, "解冻"),
    SETTLE(30, "结算发放"),
    REVERSE_FROZEN(40, "冲正-冻结"),
    REVERSE_SETTLEABLE(41, "冲正-可结算"),
    REVERSE_PAID(42, "冲正-已发放"),
    ADJUST(50, "人工调整"),
    DEDUCT(60, "追回抵扣");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusLedgerEntryTypeEnum::getType).toArray(Integer[]::new);

    /**
     * 流水类型
     */
    private final Integer type;
    /**
     * 流水类型名
     */
    private final String name;

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
