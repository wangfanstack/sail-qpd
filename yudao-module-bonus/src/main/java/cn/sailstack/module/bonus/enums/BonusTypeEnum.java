package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 奖金类型
 * <p>
 * 直推佣金与增量佣金是不同奖金类型：增量佣金的订单级唯一约束不影响同一订单按独立规则计算的直推佣金。
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusTypeEnum implements ArrayValuable<Integer> {

    DIRECT(10, "直推佣金"),
    INCREMENTAL(20, "增量佣金"),
    PEER(30, "平级奖励"),
    SUPPORT(40, "帮扶奖金");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusTypeEnum::getType).toArray(Integer[]::new);

    /**
     * 奖金类型
     */
    private final Integer type;
    /**
     * 奖金类型名
     */
    private final String name;

    /**
     * 是否增量佣金；增量佣金在全部奖金中享有「一单一条」的订单级唯一约束
     *
     * @param type 奖金类型
     * @return 是否增量佣金
     */
    public static boolean isIncremental(Integer type) {
        return INCREMENTAL.getType().equals(type);
    }

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
