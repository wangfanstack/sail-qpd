package cn.sailstack.module.bonus.controller.admin.config.vo.productrule;

import io.swagger.v3.oas.annotations.media.Schema;
import jakarta.validation.constraints.*;
import lombok.Data;

import java.math.BigDecimal;
import java.time.LocalDateTime;

@Schema(description = "管理后台 - 商品奖金规则创建 Request VO（新增一个版本，不覆盖历史版本）")
@Data
public class BonusProductRuleCreateReqVO {

    @Schema(description = "商品 SPU 编号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    @NotNull(message = "商品 SPU 编号不能为空")
    private Long spuId;

    @Schema(description = "商品 SKU 编号；为空表示新增该 SPU 的默认规则", example = "1")
    private Long skuId;

    @Schema(description = "是否尊享礼包", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    @NotNull(message = "是否尊享礼包不能为空")
    private Boolean isGiftPackage;

    @Schema(description = "是否参与尊享礼包直推佣金", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    @NotNull(message = "是否参与直推佣金不能为空")
    private Boolean directEnabled;

    @Schema(description = "是否参与老板增量佣金", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    @NotNull(message = "是否参与增量佣金不能为空")
    private Boolean incrementalEnabled;

    @Schema(description = "是否计入市场业绩 PV", requiredMode = Schema.RequiredMode.REQUIRED, example = "true")
    @NotNull(message = "是否计入市场业绩不能为空")
    private Boolean marketEnabled;

    @Schema(description = "单品 PV，与销售价分开维护", requiredMode = Schema.RequiredMode.REQUIRED, example = "120.0000")
    @NotNull(message = "单品 PV 不能为空")
    @DecimalMin(value = "0", message = "单品 PV 不能为负")
    @Digits(integer = 14, fraction = 4, message = "单品 PV 最多 14 位整数、4 位小数")
    private BigDecimal unitPv;

    @Schema(description = "生效时间；支付时间落在本版本生效时间与下一版本生效时间之间时适用本版本", requiredMode = Schema.RequiredMode.REQUIRED)
    @NotNull(message = "生效时间不能为空")
    private LocalDateTime effectiveTime;

    @Schema(description = "变更原因", requiredMode = Schema.RequiredMode.REQUIRED, example = "首发定价")
    @NotBlank(message = "变更原因不能为空")
    @Size(max = 255, message = "变更原因不能超过 255 个字符")
    private String reason;

    @Schema(description = "备注")
    @Size(max = 500, message = "备注不能超过 500 个字符")
    private String remark;

}
