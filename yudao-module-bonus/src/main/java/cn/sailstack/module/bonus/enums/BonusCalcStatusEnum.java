package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 计算记录状态
 * <p>
 * 流转：冻结 → 已解冻 → 已结算；冻结、已解冻、已结算均可经审批冲正转为已冲正；影子记录只用于对账、不入账。
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusCalcStatusEnum implements ArrayValuable<Integer> {

    FROZEN(10, "冻结"),
    UNFROZEN(20, "已解冻"),
    SETTLED(30, "已结算"),
    REVERSED(40, "已冲正"),
    INVALID(50, "已作废"),
    SHADOW(90, "影子");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusCalcStatusEnum::getStatus).toArray(Integer[]::new);

    /**
     * 状态
     */
    private final Integer status;
    /**
     * 状态名
     */
    private final String name;

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
