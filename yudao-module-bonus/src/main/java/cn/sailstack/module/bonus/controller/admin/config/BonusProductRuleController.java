package cn.sailstack.module.bonus.controller.admin.config;

import cn.sailstack.framework.common.pojo.CommonResult;
import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRulePageReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleRespVO;
import cn.sailstack.module.bonus.convert.config.BonusConfigConvert;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import cn.sailstack.module.bonus.service.config.BonusProductRuleService;
import io.swagger.v3.oas.annotations.Operation;
import io.swagger.v3.oas.annotations.Parameter;
import io.swagger.v3.oas.annotations.tags.Tag;
import org.springframework.security.access.prepost.PreAuthorize;
import org.springframework.validation.annotation.Validated;
import org.springframework.web.bind.annotation.*;

import jakarta.annotation.Resource;
import jakarta.validation.Valid;

import static cn.sailstack.framework.common.pojo.CommonResult.success;

@Tag(name = "管理后台 - 商品奖金规则")
@RestController
@RequestMapping("/bonus/product-rule")
@Validated
public class BonusProductRuleController {

    @Resource
    private BonusProductRuleService productRuleService;

    @PostMapping("/create")
    @Operation(summary = "新增商品奖金规则版本")
    @PreAuthorize("@ss.hasPermission('bonus:product-rule:create')")
    public CommonResult<Long> createProductRule(@Valid @RequestBody BonusProductRuleCreateReqVO createReqVO) {
        return success(productRuleService.createProductRule(createReqVO));
    }

    @GetMapping("/get")
    @Operation(summary = "获得商品奖金规则版本")
    @Parameter(name = "id", description = "编号", required = true, example = "1")
    @PreAuthorize("@ss.hasPermission('bonus:product-rule:query')")
    public CommonResult<BonusProductRuleRespVO> getProductRule(@RequestParam("id") Long id) {
        return success(BonusConfigConvert.INSTANCE.convertProductRule(productRuleService.getProductRule(id)));
    }

    @GetMapping("/page")
    @Operation(summary = "获得商品奖金规则版本分页")
    @PreAuthorize("@ss.hasPermission('bonus:product-rule:query')")
    public CommonResult<PageResult<BonusProductRuleRespVO>> getProductRulePage(@Valid BonusProductRulePageReqVO pageReqVO) {
        return success(BonusConfigConvert.INSTANCE.convertProductRulePage(productRuleService.getProductRulePage(pageReqVO)));
    }

}
