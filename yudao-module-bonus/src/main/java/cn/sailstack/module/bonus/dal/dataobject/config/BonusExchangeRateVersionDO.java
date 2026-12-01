package cn.sailstack.module.bonus.dal.dataobject.config;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.math.BigDecimal;
import java.time.LocalDateTime;

/**
 * PV 兑人民币换算率版本 DO
 * <p>
 * 只追加。当前默认 1 PV = 1 元人民币；订单支付成功时锁定当时适用的版本。
 *
 * @author sailstack
 */
@TableName("bonus_exchange_rate_version")
@KeySequence("bonus_exchange_rate_version_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusExchangeRateVersionDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 版本号；从 1 递增
     */
    private Integer version;
    /**
     * 换算率；1 PV 兑人民币的金额（元）
     */
    private BigDecimal rate;
    /**
     * 生效时间
     */
    private LocalDateTime effectiveTime;
    /**
     * 变更原因
     */
    private String reason;
    /**
     * 备注
     */
    private String remark;

}
