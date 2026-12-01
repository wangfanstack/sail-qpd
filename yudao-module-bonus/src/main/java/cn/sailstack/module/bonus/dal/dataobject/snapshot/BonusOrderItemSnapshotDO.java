package cn.sailstack.module.bonus.dal.dataobject.snapshot;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.math.BigDecimal;

/**
 * 订单明细奖金快照 DO：每条明细的数量、单品 PV、明细 PV 与参与开关
 * <p>
 * 只追加、不可变。
 *
 * @author sailstack
 */
@TableName("bonus_order_item_snapshot")
@KeySequence("bonus_order_item_snapshot_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusOrderItemSnapshotDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 所属快照头
     *
     * 关联 bonus_order_snapshot 的 id 编号
     */
    private Long snapshotId;
    /**
     * 来源订单编号
     */
    private Long orderId;
    /**
     * 来源订单明细编号
     *
     * 关联 trade_order_item 的 id 编号
     */
    private Long orderItemId;
    /**
     * 商品 SPU 编号
     */
    private Long spuId;
    /**
     * 商品 SKU 编号
     */
    private Long skuId;
    /**
     * 购买数量
     */
    private Integer count;
    /**
     * 支付时锁定的单品 PV
     */
    private BigDecimal unitPv;
    /**
     * 明细 PV；数量 × 单品 PV
     */
    private BigDecimal itemPv;
    /**
     * 支付时该商品是否参与直推佣金
     */
    private Boolean directEnabled;
    /**
     * 支付时该商品是否参与增量佣金
     */
    private Boolean incrementalEnabled;
    /**
     * 锁定的商品奖金规则版本
     *
     * 关联 bonus_product_rule_version 的 id 编号
     */
    private Long productRuleVersionId;

}
