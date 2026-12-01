package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 操作结果
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusOperateResultEnum implements ArrayValuable<Integer> {

    SUCCESS(0, "成功"),
    FAILURE(10, "失败");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusOperateResultEnum::getResult).toArray(Integer[]::new);

    /**
     * 结果
     */
    private final Integer result;
    /**
     * 结果名
     */
    private final String name;

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
