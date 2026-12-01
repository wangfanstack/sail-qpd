package cn.sailstack.module.bonus.dal.dataobject.identity;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableField;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import com.baomidou.mybatisplus.extension.handlers.JacksonTypeHandler;
import lombok.*;

import java.time.LocalDateTime;
import java.util.List;
import java.util.Map;

/**
 * 会员身份事件 DO：分销员授予/撤销、老板晋升/撤销
 * <p>
 * 只追加：不更新、不删除。撤销身份也是新增一条事件，仅影响撤销时点之后的新订单，历史订单与已产生奖金不动。
 *
 * @author sailstack
 */
@TableName(value = "bonus_identity_event", autoResultMap = true)
@KeySequence("bonus_identity_event_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusIdentityEventDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 会员编号
     *
     * 关联 member_user 的 id 编号
     */
    private Long memberId;
    /**
     * 事件类型
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusIdentityEventTypeEnum}
     */
    private Integer eventType;
    /**
     * 生效时间；晋升事件即增量奖资格生效时间
     */
    private LocalDateTime effectiveTime;
    /**
     * 来源
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusOperateSourceEnum}
     */
    private Integer source;
    /**
     * 触发本次事件的有效直推会员编号数组；如晋升时的两名直推
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private List<Long> triggerReferralIds;
    /**
     * 依据的礼包订单编号
     *
     * 关联 trade_order 的 id 编号
     */
    private Long refOrderId;
    /**
     * 凭证；承诺书、培训、考试时间等（本期流程未建设，可空）
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private Map<String, Object> evidence;
    /**
     * 适用的奖金规则版本
     *
     * 关联 bonus_rule_version 的 id 编号
     */
    private Long ruleVersionId;
    /**
     * 幂等键；同一事件重复触发只落一条
     */
    private String idempotentKey;
    /**
     * 原因
     */
    private String reason;
    /**
     * 操作人编号；后台用户 system_users 的 id 编号，系统自动为空
     */
    private Long operatorId;

}
