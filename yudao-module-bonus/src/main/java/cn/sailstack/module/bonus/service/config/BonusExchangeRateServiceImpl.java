package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.common.util.json.JsonUtils;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRatePageReqVO;
import cn.sailstack.module.bonus.convert.config.BonusConfigConvert;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusExchangeRateVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.mysql.config.BonusExchangeRateVersionMapper;
import cn.sailstack.module.bonus.service.log.BonusOperationLogService;
import lombok.extern.slf4j.Slf4j;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.validation.annotation.Validated;

import jakarta.annotation.Resource;

import static cn.sailstack.module.bonus.service.log.BonusOperationLogService.BIZ_TYPE_EXCHANGE_RATE;

/**
 * PV 兑人民币换算率版本 Service 实现类
 *
 * @author sailstack
 */
@Service
@Validated
@Slf4j
public class BonusExchangeRateServiceImpl implements BonusExchangeRateService {

    @Resource
    private BonusExchangeRateVersionMapper exchangeRateVersionMapper;
    @Resource
    private BonusOperationLogService operationLogService;

    @Override
    @Transactional(rollbackFor = Exception.class)
    public Long createExchangeRate(BonusExchangeRateCreateReqVO createReqVO) {
        // 1. 计算版本号：全局递增
        Integer version = exchangeRateVersionMapper.selectMaxVersion() + 1;
        // 2. 新增版本（只追加，不覆盖历史版本）
        BonusExchangeRateVersionDO exchangeRate = BonusConfigConvert.INSTANCE.convert(createReqVO).setVersion(version);
        exchangeRateVersionMapper.insert(exchangeRate);
        log.info("[createExchangeRate][新增第 {} 版，1 PV = {} 元，生效时间({})]", version, createReqVO.getRate(),
                createReqVO.getEffectiveTime());
        // 3. 操作审计
        operationLogService.createOperationLog(BonusOperationLogDO.builder()
                .action(ACTION_CREATE).bizType(BIZ_TYPE_EXCHANGE_RATE).bizId(exchangeRate.getId())
                .afterValue(JsonUtils.parseMap(JsonUtils.toJsonString(exchangeRate)))
                .reason(createReqVO.getReason()).build());
        return exchangeRate.getId();
    }

    @Override
    public BonusExchangeRateVersionDO getExchangeRate(Long id) {
        return exchangeRateVersionMapper.selectById(id);
    }

    @Override
    public PageResult<BonusExchangeRateVersionDO> getExchangeRatePage(BonusExchangeRatePageReqVO pageReqVO) {
        return exchangeRateVersionMapper.selectPage(pageReqVO);
    }

}
