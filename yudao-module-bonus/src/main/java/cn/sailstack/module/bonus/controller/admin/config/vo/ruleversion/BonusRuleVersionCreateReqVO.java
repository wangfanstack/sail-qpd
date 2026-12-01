package cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion;

import io.swagger.v3.oas.annotations.media.Schema;
import jakarta.validation.constraints.*;
import lombok.Data;

import java.math.BigDecimal;
import java.time.LocalDateTime;

@Schema(description = "管理后台 - 奖金规则版本创建 Request VO（新增一个版本，不覆盖历史版本）")
@Data
public class BonusRuleVersionCreateReqVO {

    @Schema(description = "直推佣金比例；推荐人第 1、2 名有效直推适用", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.3000")
    @NotNull(message = "直推佣金比例（第 1、2 名）不能为空")
    @DecimalMin(value = "0", message = "比例不能为负")
    @DecimalMax(value = "1", message = "比例不能大于 1")
    @Digits(integer = 1, fraction = 4, message = "比例最多 1 位整数、4 位小数")
    private BigDecimal directFirstRate;

    @Schema(description = "直推佣金比例；推荐人已晋升老板后第 3 名及以后适用", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.5500")
    @NotNull(message = "直推佣金比例（老板第 3 名起）不能为空")
    @DecimalMin(value = "0", message = "比例不能为负")
    @DecimalMax(value = "1", message = "比例不能大于 1")
    @Digits(integer = 1, fraction = 4, message = "比例最多 1 位整数、4 位小数")
    private BigDecimal directBossRate;

    @Schema(description = "老板增量佣金比例", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.2500")
    @NotNull(message = "增量佣金比例不能为空")
    @DecimalMin(value = "0", message = "比例不能为负")
    @DecimalMax(value = "1", message = "比例不能大于 1")
    @Digits(integer = 1, fraction = 4, message = "比例最多 1 位整数、4 位小数")
    private BigDecimal incrementalRate;

    @Schema(description = "平级奖励比例", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.4000")
    @NotNull(message = "平级奖励比例不能为空")
    @DecimalMin(value = "0", message = "比例不能为负")
    @DecimalMax(value = "1", message = "比例不能大于 1")
    @Digits(integer = 1, fraction = 4, message = "比例最多 1 位整数、4 位小数")
    private BigDecimal peerRate;

    @Schema(description = "帮扶奖金池比例", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.2000")
    @NotNull(message = "帮扶奖金池比例不能为空")
    @DecimalMin(value = "0", message = "比例不能为负")
    @DecimalMax(value = "1", message = "比例不能大于 1")
    @Digits(integer = 1, fraction = 4, message = "比例最多 1 位整数、4 位小数")
    private BigDecimal supportRate;

    @Schema(description = "奖金算法版本标识", requiredMode = Schema.RequiredMode.REQUIRED, example = "v1.7")
    @NotBlank(message = "算法版本不能为空")
    @Size(max = 32, message = "算法版本不能超过 32 个字符")
    private String algorithmVersion;

    @Schema(description = "生效时间；支付时间落在本版本生效时间与下一版本生效时间之间时适用本版本", requiredMode = Schema.RequiredMode.REQUIRED)
    @NotNull(message = "生效时间不能为空")
    private LocalDateTime effectiveTime;

    @Schema(description = "变更原因", requiredMode = Schema.RequiredMode.REQUIRED, example = "按 V1.7 需求初始化")
    @NotBlank(message = "变更原因不能为空")
    @Size(max = 255, message = "变更原因不能超过 255 个字符")
    private String reason;

    @Schema(description = "备注")
    @Size(max = 500, message = "备注不能超过 500 个字符")
    private String remark;

}
