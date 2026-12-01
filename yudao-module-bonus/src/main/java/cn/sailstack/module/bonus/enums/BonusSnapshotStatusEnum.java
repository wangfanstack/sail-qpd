package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.core.ArrayValuable;
import lombok.AllArgsConstructor;
import lombok.Getter;

import java.util.Arrays;

/**
 * 奖金 - 订单支付快照状态
 * <p>
 * 快照只追加、不可变。不完整的快照不计奖，转人工诊断；跳过表示订单不具备计奖前提（如无推荐关系）。
 *
 * @author sailstack
 */
@Getter
@AllArgsConstructor
public enum BonusSnapshotStatusEnum implements ArrayValuable<Integer> {

    COMPLETE(10, "完整"),
    INCOMPLETE(20, "不完整"),
    SKIPPED(30, "跳过");

    public static final Integer[] ARRAYS = Arrays.stream(values()).map(BonusSnapshotStatusEnum::getStatus).toArray(Integer[]::new);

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
