package cn.sailstack.module.ai1.controller.admin.creation.video.vo;

import cn.sailstack.framework.common.pojo.PageParam;
import cn.sailstack.framework.common.validation.InEnum;
import cn.sailstack.module.ai1.enums.creation.video.AiVideoTypeEnum;
import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;

/**
 * @author 芋道源码
 */
@Schema(description = "管理后台 - AI 视频公开作品分页 Request VO")
@Data
public class AiVideoPublicPageReqVO extends PageParam {

    @Schema(description = "创作类型", example = "1")
    @InEnum(AiVideoTypeEnum.class)
    private Integer type;

    @Schema(description = "提示词，模糊匹配", example = "橘猫")
    private String prompt;

}
