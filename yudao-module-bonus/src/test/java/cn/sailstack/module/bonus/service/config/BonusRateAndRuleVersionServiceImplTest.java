package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.test.core.ut.BaseDbUnitTest;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRatePageReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionPageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusExchangeRateVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.mysql.log.BonusOperationLogMapper;
import cn.sailstack.module.bonus.framework.mybatis.config.BonusMybatisConfiguration;
import cn.sailstack.module.bonus.service.log.BonusOperationLogServiceImpl;
import org.junit.jupiter.api.Test;
import org.springframework.context.annotation.Import;

import jakarta.annotation.Resource;
import java.math.BigDecimal;
import java.time.LocalDateTime;

import static cn.sailstack.module.bonus.service.log.BonusOperationLogService.BIZ_TYPE_EXCHANGE_RATE;
import static cn.sailstack.module.bonus.service.log.BonusOperationLogService.BIZ_TYPE_RULE_VERSION;
import static org.junit.jupiter.api.Assertions.*;

/**
 * {@link BonusExchangeRateServiceImpl} 与 {@link BonusRuleVersionServiceImpl} 的单元测试
 *
 * @author sailstack
 */
@Import({BonusExchangeRateServiceImpl.class, BonusRuleVersionServiceImpl.class, BonusOperationLogServiceImpl.class,
        BonusMybatisConfiguration.class})
public class BonusRateAndRuleVersionServiceImplTest extends BaseDbUnitTest {

    private static final LocalDateTime EFFECTIVE_TIME = LocalDateTime.of(2026, 12, 1, 0, 0, 0);

    @Resource
    private BonusExchangeRateServiceImpl exchangeRateService;
    @Resource
    private BonusRuleVersionServiceImpl ruleVersionService;
    @Resource
    private BonusOperationLogMapper operationLogMapper;

    // ========== PV 换算率 ==========

    @Test
    public void testCreateExchangeRate_versionIncrements() {
        // 当前默认 1 PV = 1 元
        Long firstId = exchangeRateService.createExchangeRate(buildExchangeRate(new BigDecimal("1.000000")));
        Long secondId = exchangeRateService.createExchangeRate(buildExchangeRate(new BigDecimal("1.200000")));

        assertEquals(1, exchangeRateService.getExchangeRate(firstId).getVersion());
        assertEquals(2, exchangeRateService.getExchangeRate(secondId).getVersion());
        assertEquals(0, new BigDecimal("1.200000").compareTo(exchangeRateService.getExchangeRate(secondId).getRate()));
        // 历史版本保留
        PageResult<BonusExchangeRateVersionDO> page = exchangeRateService.getExchangeRatePage(new BonusExchangeRatePageReqVO());
        assertEquals(2, page.getTotal());
        // 审计日志
        assertEquals(1, operationLogMapper.selectListByBiz(BIZ_TYPE_EXCHANGE_RATE, secondId).size());
    }

    @Test
    public void testGetExchangeRate_notExists() {
        assertNull(exchangeRateService.getExchangeRate(4096L));
    }

    // ========== 奖金规则版本 ==========

    @Test
    public void testCreateRuleVersion_v17Rates() {
        // V1.7 确认的比例：30% / 55% / 25% / 40% / 20%
        Long id = ruleVersionService.createRuleVersion(buildRuleVersion());
        BonusRuleVersionDO rule = ruleVersionService.getRuleVersion(id);
        assertNotNull(rule);
        assertEquals(1, rule.getVersion());
        assertEquals(0, new BigDecimal("0.3000").compareTo(rule.getDirectFirstRate()));
        assertEquals(0, new BigDecimal("0.5500").compareTo(rule.getDirectBossRate()));
        assertEquals(0, new BigDecimal("0.2500").compareTo(rule.getIncrementalRate()));
        assertEquals(0, new BigDecimal("0.4000").compareTo(rule.getPeerRate()));
        assertEquals(0, new BigDecimal("0.2000").compareTo(rule.getSupportRate()));
        assertEquals("v1.7", rule.getAlgorithmVersion());
        assertEquals(EFFECTIVE_TIME, rule.getEffectiveTime());
        assertEquals(1, operationLogMapper.selectListByBiz(BIZ_TYPE_RULE_VERSION, id).size());
    }

    @Test
    public void testCreateRuleVersion_versionIncrements() {
        ruleVersionService.createRuleVersion(buildRuleVersion());
        Long secondId = ruleVersionService.createRuleVersion(buildRuleVersion().setAlgorithmVersion("v1.7.1"));
        assertEquals(2, ruleVersionService.getRuleVersion(secondId).getVersion());
        assertEquals(2, ruleVersionService.getRuleVersionPage(new BonusRuleVersionPageReqVO()).getTotal());
    }

    private BonusExchangeRateCreateReqVO buildExchangeRate(BigDecimal rate) {
        BonusExchangeRateCreateReqVO reqVO = new BonusExchangeRateCreateReqVO();
        reqVO.setRate(rate);
        reqVO.setEffectiveTime(EFFECTIVE_TIME);
        reqVO.setReason("业务口径调整");
        return reqVO;
    }

    private BonusRuleVersionCreateReqVO buildRuleVersion() {
        BonusRuleVersionCreateReqVO reqVO = new BonusRuleVersionCreateReqVO();
        reqVO.setDirectFirstRate(new BigDecimal("0.3000"));
        reqVO.setDirectBossRate(new BigDecimal("0.5500"));
        reqVO.setIncrementalRate(new BigDecimal("0.2500"));
        reqVO.setPeerRate(new BigDecimal("0.4000"));
        reqVO.setSupportRate(new BigDecimal("0.2000"));
        reqVO.setAlgorithmVersion("v1.7");
        reqVO.setEffectiveTime(EFFECTIVE_TIME);
        reqVO.setReason("按 V1.7 需求初始化");
        return reqVO;
    }

}
