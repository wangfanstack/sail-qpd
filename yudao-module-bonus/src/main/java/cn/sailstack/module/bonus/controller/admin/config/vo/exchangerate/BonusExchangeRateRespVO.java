package cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate;

import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;

import java.math.BigDecimal;
import java.time.LocalDateTime;

@Schema(description = "管理后台 - PV 换算率版本 Response VO")
@Data
public class BonusExchangeRateRespVO {

    @Schema(description = "编号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Long id;

    @Schema(description = "版本号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Integer version;

    @Schema(description = "换算率：1 PV 兑人民币的金额（元）", requiredMode = Schema.RequiredMode.REQUIRED, example = "1.000000")
    private BigDecimal rate;

    @Schema(description = "生效时间", requiredMode = Schema.RequiredMode.REQUIRED)
    private LocalDateTime effectiveTime;

    @Schema(description = "变更原因")
    private String reason;

    @Schema(description = "备注")
    private String remark;

    @Schema(description = "创建时间", requiredMode = Schema.RequiredMode.REQUIRED)
    private LocalDateTime createTime;

}
