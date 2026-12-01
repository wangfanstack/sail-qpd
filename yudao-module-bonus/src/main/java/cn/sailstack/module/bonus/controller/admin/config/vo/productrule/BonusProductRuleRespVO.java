package cn.sailstack.module.bonus.controller.admin.config.vo.productrule;

import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;

import java.math.BigDecimal;
import java.time.LocalDateTime;

@Schema(description = "管理后台 - 商品奖金规则 Response VO")
@Data
public class BonusProductRuleRespVO {

    @Schema(description = "编号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Long id;

    @Schema(description = "商品 SPU 编号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Long spuId;

    @Schema(description = "商品 SKU 编号；0 表示 SPU 默认规则", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Long skuId;

    @Schema(description = "版本号；同一 SKU 内递增", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Integer version;

    @Schema(description = "是否尊享礼包", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    private Boolean isGiftPackage;

    @Schema(description = "是否参与尊享礼包直推佣金", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    private Boolean directEnabled;

    @Schema(description = "是否参与老板增量佣金", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    private Boolean incrementalEnabled;

    @Schema(description = "是否计入市场业绩 PV", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    private Boolean marketEnabled;

    @Schema(description = "单品 PV", requiredMode = Schema.RequiredMode.REQUIRED, example = "120.0000")
    private BigDecimal unitPv;

    @Schema(description = "生效时间", requiredMode = Schema.RequiredMode.REQUIRED)
    private LocalDateTime effectiveTime;

    @Schema(description = "变更原因")
    private String reason;

    @Schema(description = "备注")
    private String remark;

    @Schema(description = "创建时间", requiredMode = Schema.RequiredMode.REQUIRED)
    private LocalDateTime createTime;

}
