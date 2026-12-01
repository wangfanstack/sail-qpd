package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.common.util.json.JsonUtils;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRulePageReqVO;
import cn.sailstack.module.bonus.convert.config.BonusConfigConvert;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.mysql.config.BonusProductRuleVersionMapper;
import cn.sailstack.module.bonus.service.log.BonusOperationLogService;
import cn.sailstack.module.product.api.sku.ProductSkuApi;
import cn.sailstack.module.product.api.sku.dto.ProductSkuRespDTO;
import cn.sailstack.module.product.api.spu.ProductSpuApi;
import cn.sailstack.module.product.api.spu.dto.ProductSpuRespDTO;
import lombok.extern.slf4j.Slf4j;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.validation.annotation.Validated;

import jakarta.annotation.Resource;

import static cn.sailstack.framework.common.exception.util.ServiceExceptionUtils.exception;
import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.PRODUCT_RULE_SKU_NOT_EXISTS;
import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.PRODUCT_RULE_SKU_NOT_IN_SPU;
import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.PRODUCT_RULE_SPU_NOT_EXISTS;
import static cn.sailstack.module.bonus.service.log.BonusOperationLogService.BIZ_TYPE_PRODUCT_RULE;

/**
 * 商品奖金规则 Service 实现类
 *
 * @author sailstack
 */
@Service
@Validated
@Slf4j
public class BonusProductRuleServiceImpl implements BonusProductRuleService {

    @Resource
    private BonusProductRuleVersionMapper productRuleVersionMapper;
    @Resource
    private BonusOperationLogService operationLogService;
    @Resource
    private ProductSpuApi productSpuApi;
    @Resource
    private ProductSkuApi productSkuApi;

    @Override
    @Transactional(rollbackFor = Exception.class)
    public Long createProductRule(BonusProductRuleCreateReqVO createReqVO) {
        // 1. 校验商品存在，且 SKU 属于该 SPU
        validateProduct(createReqVO.getSpuId(), createReqVO.getSkuId());
        // 2. 计算 SKU 维度的版本号：同一 SKU 内递增；未指定 SKU 时写该 SPU 的默认规则
        Long skuId = createReqVO.getSkuId() != null ? createReqVO.getSkuId()
                : BonusProductRuleVersionDO.SPU_DEFAULT_SKU_ID;
        Integer version = productRuleVersionMapper.selectMaxVersionBySkuId(skuId) + 1;
        // 3. 新增版本（只追加，不覆盖历史版本）
        BonusProductRuleVersionDO productRule = BonusConfigConvert.INSTANCE.convert(createReqVO)
                .setSkuId(skuId).setVersion(version);
        productRuleVersionMapper.insert(productRule);
        log.info("[createProductRule][spuId({}) skuId({}) 新增第 {} 版，PV({})]", createReqVO.getSpuId(), skuId,
                version, createReqVO.getUnitPv());
        // 4. 操作审计：记录新增后的完整值
        operationLogService.createOperationLog(BonusOperationLogDO.builder()
                .action(ACTION_CREATE).bizType(BIZ_TYPE_PRODUCT_RULE).bizId(productRule.getId())
                .afterValue(JsonUtils.parseMap(JsonUtils.toJsonString(productRule)))
                .reason(createReqVO.getReason()).build());
        return productRule.getId();
    }

    @Override
    public BonusProductRuleVersionDO getProductRule(Long id) {
        return productRuleVersionMapper.selectById(id);
    }

    @Override
    public PageResult<BonusProductRuleVersionDO> getProductRulePage(BonusProductRulePageReqVO pageReqVO) {
        return productRuleVersionMapper.selectPage(pageReqVO);
    }

    private void validateProduct(Long spuId, Long skuId) {
        ProductSpuRespDTO spu = productSpuApi.getSpu(spuId);
        if (spu == null) {
            throw exception(PRODUCT_RULE_SPU_NOT_EXISTS, spuId);
        }
        if (skuId == null) {
            return;
        }
        ProductSkuRespDTO sku = productSkuApi.getSku(skuId);
        if (sku == null) {
            throw exception(PRODUCT_RULE_SKU_NOT_EXISTS, skuId);
        }
        if (!spuId.equals(sku.getSpuId())) {
            throw exception(PRODUCT_RULE_SKU_NOT_IN_SPU, skuId, spuId);
        }
    }

}
