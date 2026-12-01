package cn.sailstack.module.bonus.dal.dataobject.config;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.math.BigDecimal;
import java.time.LocalDateTime;

/**
 * 商品奖金规则版本 DO：单品 PV 与参与各类奖金的开关
 * <p>
 * 只追加：每次变更新增一个版本，不覆盖历史版本。订单支付成功时锁定当时适用的版本，后续调价不影响历史快照。
 * 商品销售价与 PV 分开维护，PV 不默认等同于售价。
 *
 * @author sailstack
 */
@TableName("bonus_product_rule_version")
@KeySequence("bonus_product_rule_version_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusProductRuleVersionDO extends TenantBaseDO {

    /**
     * SKU 编号为 0 时，表示该 SPU 的默认规则
     */
    public static final Long SPU_DEFAULT_SKU_ID = 0L;

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 商品 SPU 编号
     *
     * 关联 product_spu 的 id 编号
     */
    private Long spuId;
    /**
     * 商品 SKU 编号；0 表示该 SPU 的默认规则
     */
    private Long skuId;
    /**
     * 版本号；同一 SKU 内从 1 递增
     */
    private Integer version;
    /**
     * 是否尊享礼包
     */
    private Boolean isGiftPackage;
    /**
     * 是否参与尊享礼包直推佣金
     */
    private Boolean directEnabled;
    /**
     * 是否参与老板增量佣金
     */
    private Boolean incrementalEnabled;
    /**
     * 是否计入市场业绩 PV
     */
    private Boolean marketEnabled;
    /**
     * 单品 PV
     */
    private BigDecimal unitPv;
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

    /**
     * 判断 SKU 编号是否表示「SPU 默认规则」
     *
     * @param skuId SKU 编号
     * @return 是否 SPU 默认规则
     */
    public static boolean isSpuDefault(Long skuId) {
        return SPU_DEFAULT_SKU_ID.equals(skuId);
    }

}
