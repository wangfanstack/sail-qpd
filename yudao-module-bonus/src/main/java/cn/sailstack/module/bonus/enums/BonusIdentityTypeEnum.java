package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 会员身份
 * <p>
 * 老板是会员个人身份，同一团队分支可以有多位老板。「第三市场拓展状态」是老板身份的业务阶段标签，
 * 不是账号停用、暂停推广或退出团队的限制状态。
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusIdentityTypeEnum implements ArrayValuable<Integer> {

    MEMBER(0, "普通会员"),
    DISTRIBUTOR(10, "分销员"),
    BOSS(20, "老板");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusIdentityTypeEnum::getIdentity).toArray(Integer[]::new);

    /**
     * 身份
     */
    private final Integer identity;
    /**
     * 身份名
     */
    private final String name;

    @Override
    public Integer[] array() {
        return ARRAYS;
    }

}
