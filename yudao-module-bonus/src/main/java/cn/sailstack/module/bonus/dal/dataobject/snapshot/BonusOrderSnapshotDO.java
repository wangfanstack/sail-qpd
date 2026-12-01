package cn.sailstack.module.bonus.dal.dataobject.snapshot;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableField;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import com.baomidou.mybatisplus.extension.handlers.JacksonTypeHandler;
import lombok.*;

import java.math.BigDecimal;
import java.time.LocalDateTime;
import java.util.List;
import java.util.Map;

/**
 * 订单支付奖金快照 DO：订单支付成功时锁定的全部计奖输入
 * <p>
 * 只追加、不可变：推荐关系、身份、序号、PV、比例、换算率、业务周在支付成功时锁定，
 * 后续改绑推荐关系、调整 PV 或轮换市场都不改写历史快照。
 *
 * @author sailstack
 */
@TableName(value = "bonus_order_snapshot", autoResultMap = true)
@KeySequence("bonus_order_snapshot_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusOrderSnapshotDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 来源订单编号
     *
     * 关联 trade_order 的 id 编号
     */
    private Long orderId;
    /**
     * 购买会员编号
     */
    private Long buyerId;
    /**
     * 购买会员的直接推荐人（支付时锁定）；无推荐关系时为空
     */
    private Long referrerId;
    /**
     * 购买会员在其推荐人有效直推中的序号（支付时锁定，不回溯）
     */
    private Integer buyerDirectSeq;
    /**
     * 推荐人身份（支付时锁定）
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusIdentityTypeEnum}
     */
    private Integer referrerIdentity;
    /**
     * 推荐人晋升老板的时间；为空表示支付时尚未取得增量奖资格
     */
    private LocalDateTime referrerBossTime;
    /**
     * 增量佣金唯一受益老板；无法唯一判定时为空并转诊断
     */
    private Long incrementalBeneficiaryId;
    /**
     * 支付时锁定的推荐关系路径；自购买会员向上
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private List<Long> referralPath;
    /**
     * 订单 PV；各明细 数量 × 单品 PV 之和
     */
    private BigDecimal orderPv;
    /**
     * 参与直推佣金的明细 PV 合计
     */
    private BigDecimal directPv;
    /**
     * 参与增量佣金的明细 PV 合计
     */
    private BigDecimal incrementalPv;
    /**
     * 支付时锁定的 PV 兑人民币换算率
     */
    private BigDecimal exchangeRate;
    /**
     * 锁定的换算率版本
     *
     * 关联 bonus_exchange_rate_version 的 id 编号
     */
    private Long rateVersionId;
    /**
     * 锁定的奖金规则版本
     *
     * 关联 bonus_rule_version 的 id 编号
     */
    private Long ruleVersionId;
    /**
     * 支付时所属业务周
     *
     * 关联 bonus_business_week 的 id 编号（阶段 4 起写入）
     */
    private Long businessWeekId;
    /**
     * 订单支付成功时间
     */
    private LocalDateTime payTime;
    /**
     * 订单实付金额；单位分
     */
    private Integer payPrice;
    /**
     * 快照状态
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusSnapshotStatusEnum}
     */
    private Integer snapshotStatus;
    /**
     * 诊断信息；快照不完整或跳过的原因
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private Map<String, Object> diagnostic;
    /**
     * 是否影子模式产生
     */
    private Boolean isShadow;

}
