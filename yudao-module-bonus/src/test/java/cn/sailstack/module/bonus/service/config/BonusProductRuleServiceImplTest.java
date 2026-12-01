package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.test.core.ut.BaseDbUnitTest;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRulePageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.mysql.config.BonusProductRuleVersionMapper;
import cn.sailstack.module.bonus.dal.mysql.log.BonusOperationLogMapper;
import cn.sailstack.module.bonus.enums.BonusOperateSourceEnum;
import cn.sailstack.module.bonus.framework.mybatis.config.BonusMybatisConfiguration;
import cn.sailstack.module.bonus.service.log.BonusOperationLogServiceImpl;
import cn.sailstack.module.product.api.sku.ProductSkuApi;
import cn.sailstack.module.product.api.sku.dto.ProductSkuRespDTO;
import cn.sailstack.module.product.api.spu.ProductSpuApi;
import cn.sailstack.module.product.api.spu.dto.ProductSpuRespDTO;
import org.junit.jupiter.api.BeforeEach;
import org.junit.jupiter.api.Test;
import org.springframework.context.annotation.Import;
import org.springframework.test.context.bean.override.mockito.MockitoBean;

import jakarta.annotation.Resource;
import java.math.BigDecimal;
import java.time.LocalDateTime;
import java.util.List;

import static cn.sailstack.framework.test.core.util.AssertUtils.assertServiceException;
import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.*;
import static cn.sailstack.module.bonus.service.log.BonusOperationLogService.BIZ_TYPE_PRODUCT_RULE;
import static org.junit.jupiter.api.Assertions.*;
import static org.mockito.Mockito.when;

/**
 * {@link BonusProductRuleServiceImpl} 的单元测试
 *
 * @author sailstack
 */
@Import({BonusProductRuleServiceImpl.class, BonusOperationLogServiceImpl.class, BonusMybatisConfiguration.class})
public class BonusProductRuleServiceImplTest extends BaseDbUnitTest {

    private static final Long SPU_ID = 1L;
    private static final Long SKU_ID = 11L;
    private static final LocalDateTime EFFECTIVE_TIME = LocalDateTime.of(2026, 12, 1, 0, 0, 0);

    @Resource
    private BonusProductRuleServiceImpl productRuleService;
    @Resource
    private BonusProductRuleVersionMapper productRuleVersionMapper;
    @Resource
    private BonusOperationLogMapper operationLogMapper;

    @MockitoBean
    private ProductSpuApi productSpuApi;
    @MockitoBean
    private ProductSkuApi productSkuApi;

    @BeforeEach
    public void setUp() {
        when(productSpuApi.getSpu(SPU_ID)).thenReturn(new ProductSpuRespDTO().setId(SPU_ID));
        when(productSkuApi.getSku(SKU_ID)).thenReturn(new ProductSkuRespDTO().setId(SKU_ID).setSpuId(SPU_ID));
    }

    @Test
    public void testCreateProductRule_success() {
        Long id = productRuleService.createProductRule(buildCreateReqVO(SKU_ID));

        // 校验记录：版本从 1 开始，字段完整落库
        BonusProductRuleVersionDO rule = productRuleVersionMapper.selectById(id);
        assertNotNull(rule);
        assertEquals(1, rule.getVersion());
        assertEquals(SPU_ID, rule.getSpuId());
        assertEquals(SKU_ID, rule.getSkuId());
        assertTrue(rule.getIsGiftPackage());
        assertTrue(rule.getDirectEnabled());
        assertTrue(rule.getIncrementalEnabled());
        assertEquals(0, new BigDecimal("120.0000").compareTo(rule.getUnitPv()));
        assertEquals(EFFECTIVE_TIME, rule.getEffectiveTime());
        // 校验审计日志：与版本同事务写入，不在登录态时记为系统
        List<BonusOperationLogDO> logs = operationLogMapper.selectListByBiz(BIZ_TYPE_PRODUCT_RULE, id);
        assertEquals(1, logs.size());
        assertEquals(BonusProductRuleService.ACTION_CREATE, logs.get(0).getAction());
        assertEquals("首发定价", logs.get(0).getReason());
        assertEquals(BonusOperateSourceEnum.SYSTEM.getSource(), logs.get(0).getOperatorType());
        assertNotNull(logs.get(0).getAfterValue());
        assertTrue(logs.get(0).getAfterValue().containsKey("unitPv"));
    }

    @Test
    public void testCreateProductRule_versionIncrementsPerSku() {
        // 同一 SKU 两次新增：版本 1、2；历史版本保留
        Long firstId = productRuleService.createProductRule(buildCreateReqVO(SKU_ID));
        productRuleService.createProductRule(buildCreateReqVO(SKU_ID));
        assertEquals(1, productRuleVersionMapper.selectById(firstId).getVersion());
        assertEquals(2, productRuleVersionMapper.selectMaxVersionBySkuId(SKU_ID));
        assertEquals(2, productRuleVersionMapper.selectList().size());
    }

    @Test
    public void testCreateProductRule_spuDefaultVersionIndependent() {
        // 未指定 SKU：写 SPU 默认规则（sku_id = 0），版本号与各 SKU 相互独立
        productRuleService.createProductRule(buildCreateReqVO(null));
        productRuleService.createProductRule(buildCreateReqVO(null));
        Long skuId = productRuleService.createProductRule(buildCreateReqVO(SKU_ID));
        assertEquals(2, productRuleVersionMapper.selectMaxVersionBySkuId(BonusProductRuleVersionDO.SPU_DEFAULT_SKU_ID));
        assertEquals(1, productRuleVersionMapper.selectById(skuId).getVersion());
        assertEquals(3, productRuleVersionMapper.selectListBySpuId(SPU_ID).size());
    }

    @Test
    public void testCreateProductRule_spuNotExists() {
        when(productSpuApi.getSpu(SPU_ID)).thenReturn(null);
        assertServiceException(() -> productRuleService.createProductRule(buildCreateReqVO(SKU_ID)),
                PRODUCT_RULE_SPU_NOT_EXISTS, SPU_ID);
        assertEquals(0, productRuleVersionMapper.selectList().size());
    }

    @Test
    public void testCreateProductRule_skuNotExists() {
        when(productSkuApi.getSku(SKU_ID)).thenReturn(null);
        assertServiceException(() -> productRuleService.createProductRule(buildCreateReqVO(SKU_ID)),
                PRODUCT_RULE_SKU_NOT_EXISTS, SKU_ID);
    }

    @Test
    public void testCreateProductRule_skuNotInSpu() {
        when(productSkuApi.getSku(SKU_ID)).thenReturn(new ProductSkuRespDTO().setId(SKU_ID).setSpuId(2L));
        assertServiceException(() -> productRuleService.createProductRule(buildCreateReqVO(SKU_ID)),
                PRODUCT_RULE_SKU_NOT_IN_SPU, SKU_ID, SPU_ID);
    }

    @Test
    public void testGetProductRulePage() {
        when(productSpuApi.getSpu(2L)).thenReturn(new ProductSpuRespDTO().setId(2L));
        when(productSkuApi.getSku(12L)).thenReturn(new ProductSkuRespDTO().setId(12L).setSpuId(2L));
        productRuleService.createProductRule(buildCreateReqVO(SKU_ID));
        productRuleService.createProductRule(buildCreateReqVO(null));
        productRuleService.createProductRule(buildCreateReqVO(12L).setSpuId(2L));

        BonusProductRulePageReqVO pageReqVO = new BonusProductRulePageReqVO();
        pageReqVO.setSpuId(SPU_ID);
        PageResult<BonusProductRuleVersionDO> page = productRuleService.getProductRulePage(pageReqVO);
        assertEquals(2, page.getTotal());
        pageReqVO.setSpuId(null);
        pageReqVO.setSkuId(SKU_ID);
        assertEquals(1, productRuleService.getProductRulePage(pageReqVO).getTotal());
    }

    private BonusProductRuleCreateReqVO buildCreateReqVO(Long skuId) {
        BonusProductRuleCreateReqVO reqVO = new BonusProductRuleCreateReqVO();
        reqVO.setSpuId(SPU_ID);
        reqVO.setSkuId(skuId);
        reqVO.setIsGiftPackage(true);
        reqVO.setDirectEnabled(true);
        reqVO.setIncrementalEnabled(true);
        reqVO.setMarketEnabled(true);
        reqVO.setUnitPv(new BigDecimal("120.0000"));
        reqVO.setEffectiveTime(EFFECTIVE_TIME);
        reqVO.setReason("首发定价");
        return reqVO;
    }

}
