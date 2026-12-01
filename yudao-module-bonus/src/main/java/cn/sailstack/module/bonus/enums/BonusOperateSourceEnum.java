package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 操作来源
 * <p>
 * 用于身份事件、操作日志等需要区分「后台人工」与「系统自动」的记录。
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusOperateSourceEnum implements ArrayValuable<Integer> {

    ADMIN(0, "后台操作"),
    SYSTEM(10, "系统自动");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusOperateSourceEnum::getSource).toArray(Integer[]::new);

    /**
     * 来源
     */
    private final Integer source;
    /**
     * 来源名
     */
    private final String name;

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
