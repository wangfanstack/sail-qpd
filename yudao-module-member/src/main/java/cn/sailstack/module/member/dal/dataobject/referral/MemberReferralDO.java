package cn.sailstack.module.member.dal.dataobject.referral;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.time.LocalDateTime;

/**
 * 会员推荐关系 DO
 * <p>
 * 一名会员只有一个推荐人（uk_tenant_member_id）。有效直推序号按 referrerId 分组、isValid 为真、bindTime 升序实时计算，
 * 订单支付时把序号快照进奖金系统的订单快照，历史订单不随推荐关系变化而回溯。
 * 后台修正推荐关系必须走审批，并记录前后值。
 *
 * @author sailstack
 */
@TableName("member_referral")
@KeySequence("member_referral_seq") // 用于 Oracle、PostgreSQL、Kingbase、DB2、H2 数据库的主键自增。如果是 MySQL 等数据库，可不写。
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class MemberReferralDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 被推荐会员编号
     *
     * 关联 MemberUserDO 的 id 编号
     */
    private Long memberId;
    /**
     * 推荐人会员编号
     *
     * 关联 MemberUserDO 的 id 编号
     */
    private Long referrerId;
    /**
     * 推荐关系绑定时间；有效直推排序依据
     */
    private LocalDateTime bindTime;
    /**
     * 来源
     *
     * 枚举 {@link cn.sailstack.module.member.enums.MemberReferralSourceEnum}
     */
    private Integer source;
    /**
     * 是否有效直推
     *
     * 注销、失效、禁用、重复账号、确认异常/欺诈的会员不计入有效直推
     */
    private Boolean isValid;
    /**
     * 无效原因；isValid 为假时填写
     */
    private String invalidReason;
    /**
     * 标记无效的时间
     */
    private LocalDateTime invalidTime;
    /**
     * 最近一次后台修正关联的审批编号
     *
     * 关联奖金系统 bonus_approval 的 id 编号；无修正时为空
     */
    private Long fixApprovalId;
    /**
     * 备注
     */
    private String remark;

}
