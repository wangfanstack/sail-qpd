package cn.sailstack.module.bonus.dal.dataobject.ledger;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.FieldStrategy;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableField;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import com.baomidou.mybatisplus.extension.handlers.JacksonTypeHandler;
import lombok.*;

import java.math.BigDecimal;
import java.time.LocalDateTime;
import java.util.Map;

/**
 * 奖金计算记录 DO：解释「为什么产生这笔奖金」
 * <p>
 * 金额类字段（基数 PV、比例、汇率、奖金 PV、人民币金额）写入后不可变；只有状态类字段允许流转。
 * 增量佣金的「一单一条」由数据库生成列 incremental_order_key 的唯一索引保证，应用层不写该列。
 *
 * @author sailstack
 */
@TableName(value = "bonus_calculation_record", autoResultMap = true)
@KeySequence("bonus_calculation_record_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusCalculationRecordDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 奖金类型
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusTypeEnum}
     */
    private Integer bonusType;
    /**
     * 受益会员编号
     */
    private Long beneficiaryId;
    /**
     * 来源会员编号（下单人或派生奖金的来源伙伴）
     */
    private Long sourceMemberId;
    /**
     * 来源订单编号；派生奖金（平级、帮扶）为空
     */
    private Long sourceOrderId;
    /**
     * 增量佣金去重键；数据库生成列，仅 bonus_type 为增量佣金时等于 source_order_id，其余为 NULL。
     * 应用层不写入该列。
     */
    @TableField(value = "incremental_order_key", insertStrategy = FieldStrategy.NEVER, updateStrategy = FieldStrategy.NEVER)
    private Long incrementalOrderKey;
    /**
     * 计奖基数 PV
     */
    private BigDecimal basePv;
    /**
     * 适用比例
     */
    private BigDecimal rate;
    /**
     * 支付时锁定的 PV 兑人民币换算率
     */
    private BigDecimal exchangeRate;
    /**
     * 奖金 PV；HALF_UP(基数 PV × 比例, 4)
     */
    private BigDecimal bonusPv;
    /**
     * 人民币金额（元）；HALF_UP(基数 PV × 比例 × 汇率, 2)
     */
    private BigDecimal amount;
    /**
     * 状态
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusCalcStatusEnum}
     */
    private Integer status;
    /**
     * 来源订单支付时所属业务周
     */
    private Long businessWeekId;
    /**
     * 实际结算周（解冻时确定）
     */
    private Long settleWeekId;
    /**
     * 结算批次
     */
    private Long settleBatchId;
    /**
     * 依据的支付快照
     */
    private Long snapshotId;
    /**
     * 适用的奖金规则版本
     */
    private Long ruleVersionId;
    /**
     * 幂等键；格式 bonus:{类型}:{来源}:{受益人}
     */
    private String idempotentKey;
    /**
     * 计算过程明细；比例来源、PV 基数、序号、身份等解释信息
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private Map<String, Object> reason;
    /**
     * 解冻时间
     */
    private LocalDateTime unfreezeTime;
    /**
     * 结算时间
     */
    private LocalDateTime settledTime;
    /**
     * 计算时间
     */
    private LocalDateTime calcTime;
    /**
     * 是否影子模式产生
     */
    private Boolean isShadow;
    /**
     * 乐观锁版本号
     */
    private Integer version;

}
