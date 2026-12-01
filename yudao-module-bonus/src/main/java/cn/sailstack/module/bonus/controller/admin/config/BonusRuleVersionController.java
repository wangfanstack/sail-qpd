package cn.sailstack.module.bonus.controller.admin.config;

import cn.sailstack.framework.common.pojo.CommonResult;
import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionPageReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionRespVO;
import cn.sailstack.module.bonus.convert.config.BonusConfigConvert;
import cn.sailstack.module.bonus.service.config.BonusRuleVersionService;
import io.swagger.v3.oas.annotations.Operation;
import io.swagger.v3.oas.annotations.Parameter;
import io.swagger.v3.oas.annotations.tags.Tag;
import org.springframework.security.access.prepost.PreAuthorize;
import org.springframework.validation.annotation.Validated;
import org.springframework.web.bind.annotation.*;

import jakarta.annotation.Resource;
import jakarta.validation.Valid;

import static cn.sailstack.framework.common.pojo.CommonResult.success;

@Tag(name = "管理后台 - 奖金规则版本")
@RestController
@RequestMapping("/bonus/rule-version")
@Validated
public class BonusRuleVersionController {

    @Resource
    private BonusRuleVersionService ruleVersionService;

    @PostMapping("/create")
    @Operation(summary = "新增奖金规则版本")
    @PreAuthorize("@ss.hasPermission('bonus:rule-version:create')")
    public CommonResult<Long> createRuleVersion(@Valid @RequestBody BonusRuleVersionCreateReqVO createReqVO) {
        return success(ruleVersionService.createRuleVersion(createReqVO));
    }

    @GetMapping("/get")
    @Operation(summary = "获得奖金规则版本")
    @Parameter(name = "id", description = "编号", required = true, example = "1")
    @PreAuthorize("@ss.hasPermission('bonus:rule-version:query')")
    public CommonResult<BonusRuleVersionRespVO> getRuleVersion(@RequestParam("id") Long id) {
        return success(BonusConfigConvert.INSTANCE.convertRuleVersion(ruleVersionService.getRuleVersion(id)));
    }

    @GetMapping("/page")
    @Operation(summary = "获得奖金规则版本分页")
    @PreAuthorize("@ss.hasPermission('bonus:rule-version:query')")
    public CommonResult<PageResult<BonusRuleVersionRespVO>> getRuleVersionPage(@Valid BonusRuleVersionPageReqVO pageReqVO) {
        return success(BonusConfigConvert.INSTANCE.convertRuleVersionPage(ruleVersionService.getRuleVersionPage(pageReqVO)));
    }

}
