package cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate;

import io.swagger.v3.oas.annotations.media.Schema;
import jakarta.validation.constraints.*;
import lombok.Data;

import java.math.BigDecimal;
import java.time.LocalDateTime;

@Schema(description = "管理后台 - PV 换算率版本创建 Request VO（新增一个版本，不覆盖历史版本）")
@Data
public class BonusExchangeRateCreateReqVO {

    @Schema(description = "换算率：1 PV 兑人民币的金额（元）", requiredMode = Schema.RequiredMode.REQUIRED, example = "1.000000")
    @NotNull(message = "换算率不能为空")
    @DecimalMin(value = "0", message = "换算率不能为负")
    @Digits(integer = 12, fraction = 6, message = "换算率最多 12 位整数、6 位小数")
    private BigDecimal rate;

    @Schema(description = "生效时间；支付时间落在本版本生效时间与下一版本生效时间之间时适用本版本", requiredMode = Schema.RequiredMode.REQUIRED)
    @NotNull(message = "生效时间不能为空")
    private LocalDateTime effectiveTime;

    @Schema(description = "变更原因", requiredMode = Schema.RequiredMode.REQUIRED, example = "业务口径调整")
    @NotBlank(message = "变更原因不能为空")
    @Size(max = 255, message = "变更原因不能超过 255 个字符")
    private String reason;

    @Schema(description = "备注")
    @Size(max = 500, message = "备注不能超过 500 个字符")
    private String remark;

}
