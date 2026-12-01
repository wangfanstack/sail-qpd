package cn.sailstack.module.bonus.dal.dataobject.config;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.math.BigDecimal;
import java.time.LocalDateTime;

/**
 * 奖金规则版本 DO：各类奖金比例与算法版本
 * <p>
 * 只追加。V1.7 确认的比例：第 1、2 名有效直推 30%；老板第 3 名及以后 55%；增量佣金 25%；平级奖励 40%；帮扶奖金池 20%。
 *
 * @author sailstack
 */
@TableName("bonus_rule_version")
@KeySequence("bonus_rule_version_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusRuleVersionDO extends TenantBaseDO {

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
     * 直推佣金比例；推荐人第 1、2 名有效直推适用
     */
    private BigDecimal directFirstRate;
    /**
     * 直推佣金比例；推荐人已晋升老板后第 3 名及以后有效直推适用
     */
    private BigDecimal directBossRate;
    /**
     * 老板增量佣金比例
     */
    private BigDecimal incrementalRate;
    /**
     * 平级奖励比例
     */
    private BigDecimal peerRate;
    /**
     * 帮扶奖金池比例
     */
    private BigDecimal supportRate;
    /**
     * 奖金算法版本标识；用于回放与审计
     */
    private String algorithmVersion;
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
