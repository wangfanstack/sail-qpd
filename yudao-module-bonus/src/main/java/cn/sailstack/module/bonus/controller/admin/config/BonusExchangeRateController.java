package cn.sailstack.module.bonus.controller.admin.config;

import cn.sailstack.framework.common.pojo.CommonResult;
import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRatePageReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateRespVO;
import cn.sailstack.module.bonus.convert.config.BonusConfigConvert;
import cn.sailstack.module.bonus.service.config.BonusExchangeRateService;
import io.swagger.v3.oas.annotations.Operation;
import io.swagger.v3.oas.annotations.Parameter;
import io.swagger.v3.oas.annotations.tags.Tag;
import org.springframework.security.access.prepost.PreAuthorize;
import org.springframework.validation.annotation.Validated;
import org.springframework.web.bind.annotation.*;

import jakarta.annotation.Resource;
import jakarta.validation.Valid;

import static cn.sailstack.framework.common.pojo.CommonResult.success;

@Tag(name = "管理后台 - PV 换算率版本")
@RestController
@RequestMapping("/bonus/exchange-rate")
@Validated
public class BonusExchangeRateController {

    @Resource
    private BonusExchangeRateService exchangeRateService;

    @PostMapping("/create")
    @Operation(summary = "新增 PV 换算率版本")
    @PreAuthorize("@ss.hasPermission('bonus:exchange-rate:create')")
    public CommonResult<Long> createExchangeRate(@Valid @RequestBody BonusExchangeRateCreateReqVO createReqVO) {
        return success(exchangeRateService.createExchangeRate(createReqVO));
    }

    @GetMapping("/get")
    @Operation(summary = "获得 PV 换算率版本")
    @Parameter(name = "id", description = "编号", required = true, example = "1")
    @PreAuthorize("@ss.hasPermission('bonus:exchange-rate:query')")
    public CommonResult<BonusExchangeRateRespVO> getExchangeRate(@RequestParam("id") Long id) {
        return success(BonusConfigConvert.INSTANCE.convertExchangeRate(exchangeRateService.getExchangeRate(id)));
    }

    @GetMapping("/page")
    @Operation(summary = "获得 PV 换算率版本分页")
    @PreAuthorize("@ss.hasPermission('bonus:exchange-rate:query')")
    public CommonResult<PageResult<BonusExchangeRateRespVO>> getExchangeRatePage(@Valid BonusExchangeRatePageReqVO pageReqVO) {
        return success(BonusConfigConvert.INSTANCE.convertExchangeRatePage(exchangeRateService.getExchangeRatePage(pageReqVO)));
    }

}
