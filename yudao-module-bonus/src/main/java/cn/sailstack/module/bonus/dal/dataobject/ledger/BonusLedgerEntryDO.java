package cn.sailstack.module.bonus.dal.dataobject.ledger;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.math.BigDecimal;
import java.time.LocalDateTime;

/**
 * 奖金账本流水 DO：记录「钱怎么变」
 * <p>
 * 只追加：禁止更新与删除。冲正 = 新增一条负数流水并以 relatedEntryId 指向原流水，原流水永不修改。
 * 会员余额不是账：余额由流水汇总而来，{@link BonusAccountDO} 只做同事务维护的快照。
 *
 * @author sailstack
 */
@TableName("bonus_ledger_entry")
@KeySequence("bonus_ledger_entry_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusLedgerEntryDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 流水号
     */
    private String entryNo;
    /**
     * 会员编号
     */
    private Long memberId;
    /**
     * 流水类型
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusLedgerEntryTypeEnum}
     */
    private Integer entryType;
    /**
     * 奖金类型；人工调整为空
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusTypeEnum}
     */
    private Integer bonusType;
    /**
     * 关联的计算记录
     */
    private Long calculationId;
    /**
     * 冻结余额增减；带符号
     */
    private BigDecimal frozenDelta;
    /**
     * 可结算余额增减；带符号
     */
    private BigDecimal settleableDelta;
    /**
     * 已发放余额增减；带符号
     */
    private BigDecimal paidDelta;
    /**
     * 待追回余额增减；带符号
     */
    private BigDecimal receivableDelta;
    /**
     * 变更后冻结余额
     */
    private BigDecimal frozenAfter;
    /**
     * 变更后可结算余额
     */
    private BigDecimal settleableAfter;
    /**
     * 变更后已发放余额
     */
    private BigDecimal paidAfter;
    /**
     * 变更后待追回余额
     */
    private BigDecimal receivableAfter;
    /**
     * 结算批次
     */
    private Long batchId;
    /**
     * 来源订单编号
     */
    private Long sourceOrderId;
    /**
     * 关联的原流水；冲正时指向被冲正的流水
     */
    private Long relatedEntryId;
    /**
     * 业务发生时间
     */
    private LocalDateTime occurredTime;
    /**
     * 幂等键；同一业务动作只落一条
     */
    private String idempotentKey;
    /**
     * 操作人编号；后台用户 system_users 的 id 编号，系统自动为空
     */
    private Long operatorId;
    /**
     * 审批人编号；需审批的动作填写
     */
    private Long approverId;
    /**
     * 备注；冲正原因、调整说明等
     */
    private String remark;

    /**
     * 是否存在余额变动；四个余额桶至少有一个增减不为零
     *
     * @return 是否存在变动
     */
    public boolean hasAnyDelta() {
        return frozenDelta.signum() != 0 || settleableDelta.signum() != 0
                || paidDelta.signum() != 0 || receivableDelta.signum() != 0;
    }

}
