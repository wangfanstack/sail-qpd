package cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion;

import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;

import java.math.BigDecimal;
import java.time.LocalDateTime;

@Schema(description = "管理后台 - 奖金规则版本 Response VO")
@Data
public class BonusRuleVersionRespVO {

    @Schema(description = "编号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Long id;

    @Schema(description = "版本号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Integer version;

    @Schema(description = "直推佣金比例；推荐人第 1、2 名有效直推适用", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.3000")
    private BigDecimal directFirstRate;

    @Schema(description = "直推佣金比例；推荐人已晋升老板后第 3 名及以后适用", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.5500")
    private BigDecimal directBossRate;

    @Schema(description = "老板增量佣金比例", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.2500")
    private BigDecimal incrementalRate;

    @Schema(description = "平级奖励比例", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.4000")
    private BigDecimal peerRate;

    @Schema(description = "帮扶奖金池比例", requiredMode = Schema.RequiredMode.REQUIRED, example = "0.2000")
    private BigDecimal supportRate;

    @Schema(description = "奖金算法版本标识", requiredMode = Schema.RequiredMode.REQUIRED, example = "v1.7")
    private String algorithmVersion;

    @Schema(description = "生效时间", requiredMode = Schema.RequiredMode.REQUIRED)
    private LocalDateTime effectiveTime;

    @Schema(description = "变更原因")
    private String reason;

    @Schema(description = "备注")
    private String remark;

    @Schema(description = "创建时间", requiredMode = Schema.RequiredMode.REQUIRED)
    private LocalDateTime createTime;

}
