package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 会员身份事件类型
 * <p>
 * 身份事件只追加，不删除、不修改；撤销身份也是新增一条事件，仅影响撤销时点之后的新订单。
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusIdentityEventTypeEnum implements ArrayValuable<Integer> {

    DISTRIBUTOR_GRANTED(10, "分销员授予"),
    DISTRIBUTOR_REVOKED(11, "分销员撤销"),
    BOSS_PROMOTED(20, "老板晋升"),
    BOSS_REVOKED(21, "老板撤销");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusIdentityEventTypeEnum::getType).toArray(Integer[]::new);

    /**
     * 事件类型
     */
    private final Integer type;
    /**
     * 事件名
     */
    private final String name;

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
