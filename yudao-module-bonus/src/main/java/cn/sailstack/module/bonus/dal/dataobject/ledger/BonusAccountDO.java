package cn.sailstack.module.bonus.dal.dataobject.ledger;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.math.BigDecimal;

/**
 * 会员奖金账户 DO：四个余额桶
 * <p>
 * 余额不是账：余额由 {@link BonusLedgerEntryDO} 流水汇总而来，本表只做与流水同事务维护的快照，供查询与每日对账。
 *
 * @author sailstack
 */
@TableName("bonus_account")
@KeySequence("bonus_account_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusAccountDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 会员编号
     */
    private Long memberId;
    /**
     * 冻结金额；订单未完成期间不可提现、不计入派生奖金基数
     */
    private BigDecimal frozenAmount;
    /**
     * 可结算金额；已解冻、待周结发放
     */
    private BigDecimal settleableAmount;
    /**
     * 已发放金额
     */
    private BigDecimal paidAmount;
    /**
     * 待追回金额；已发放后被审批冲正的部分，优先从未来可结算奖金抵扣
     */
    private BigDecimal receivableAmount;
    /**
     * 乐观锁版本号
     */
    private Integer version;

}
