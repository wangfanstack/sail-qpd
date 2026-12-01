package cn.sailstack.module.bonus.controller.admin.config.vo.productrule;

import cn.sailstack.framework.common.pojo.PageParam;
import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;
import lombok.EqualsAndHashCode;
import lombok.ToString;
import org.springframework.format.annotation.DateTimeFormat;

import java.time.LocalDateTime;

import static cn.sailstack.framework.common.util.date.DateUtils.FORMAT_YEAR_MONTH_DAY_HOUR_MINUTE_SECOND;

@Schema(description = "管理后台 - 商品奖金规则分页 Request VO")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
public class BonusProductRulePageReqVO extends PageParam {

    @Schema(description = "商品 SPU 编号", example = "1")
    private Long spuId;

    @Schema(description = "商品 SKU 编号；0 表示 SPU 默认规则", example = "1")
    private Long skuId;

    @Schema(description = "是否尊享礼包", example = "true")
    private Boolean isGiftPackage;

    @Schema(description = "创建时间")
    @DateTimeFormat(pattern = FORMAT_YEAR_MONTH_DAY_HOUR_MINUTE_SECOND)
    private LocalDateTime[] createTime;

}
