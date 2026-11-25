package cn.sailstack.module.ai1.controller.admin.skill.vo.skill;

import cn.sailstack.framework.common.enums.CommonStatusEnum;
import cn.sailstack.framework.common.pojo.PageParam;
import cn.sailstack.framework.common.validation.InEnum;
import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;
import lombok.EqualsAndHashCode;
import lombok.ToString;

@Schema(description = "管理后台 - AI1 SKILL 分页 Request VO")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
public class Ai1SkillPageReqVO extends PageParam {

    @Schema(description = "名称，模糊匹配", example = "pdf")
    private String name;

    @Schema(description = "状态", example = "0")
    @InEnum(CommonStatusEnum.class)
    private Integer status;

}
