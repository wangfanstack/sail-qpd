package cn.sailstack.module.member.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 会员推荐关系 - 来源
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum MemberReferralSourceEnum implements ArrayValuable<Integer> {

    REGISTER(0, "注册绑定"),
    ADMIN_FIX(10, "后台修正");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(MemberReferralSourceEnum::getSource).toArray(Integer[]::new);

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
