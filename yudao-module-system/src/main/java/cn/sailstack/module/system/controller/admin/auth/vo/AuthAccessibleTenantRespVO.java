package cn.sailstack.module.system.controller.admin.auth.vo;

import io.swagger.v3.oas.annotations.media.Schema;
import lombok.Data;

/**
 * @author 帆源码
 */
@Schema(description = "管理后台 - 账号可访问租户 Response VO")
@Data
public class AuthAccessibleTenantRespVO {

    @Schema(description = "租户编号", requiredMode = Schema.RequiredMode.REQUIRED, example = "1")
    private Long tenantId;

    @Schema(description = "租户名称", requiredMode = Schema.RequiredMode.REQUIRED, example = "帆源码")
    private String name;

    @Schema(description = "租户状态（0正常 1停用），前端可据此置灰不可切换的租户", requiredMode = Schema.RequiredMode.REQUIRED, example = "0")
    private Integer status;

}
