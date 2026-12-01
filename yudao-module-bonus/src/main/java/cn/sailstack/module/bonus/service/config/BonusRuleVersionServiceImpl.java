package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.common.util.json.JsonUtils;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionPageReqVO;
import cn.sailstack.module.bonus.convert.config.BonusConfigConvert;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.mysql.config.BonusRuleVersionMapper;
import cn.sailstack.module.bonus.service.log.BonusOperationLogService;
import lombok.extern.slf4j.Slf4j;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.validation.annotation.Validated;

import jakarta.annotation.Resource;

import static cn.sailstack.module.bonus.service.log.BonusOperationLogService.BIZ_TYPE_RULE_VERSION;

/**
 * 奖金规则版本 Service 实现类
 *
 * @author sailstack
 */
@Service
@Validated
@Slf4j
public class BonusRuleVersionServiceImpl implements BonusRuleVersionService {

    @Resource
    private BonusRuleVersionMapper ruleVersionMapper;
    @Resource
    private BonusOperationLogService operationLogService;

    @Override
    @Transactional(rollbackFor = Exception.class)
    public Long createRuleVersion(BonusRuleVersionCreateReqVO createReqVO) {
        // 1. 计算版本号：全局递增
        Integer version = ruleVersionMapper.selectMaxVersion() + 1;
        // 2. 新增版本（只追加，不覆盖历史版本）
        BonusRuleVersionDO ruleVersion = BonusConfigConvert.INSTANCE.convert(createReqVO).setVersion(version);
        ruleVersionMapper.insert(ruleVersion);
        log.info("[createRuleVersion][新增第 {} 版，算法版本({})，生效时间({})]", version,
                createReqVO.getAlgorithmVersion(), createReqVO.getEffectiveTime());
        // 3. 操作审计
        operationLogService.createOperationLog(BonusOperationLogDO.builder()
                .action(ACTION_CREATE).bizType(BIZ_TYPE_RULE_VERSION).bizId(ruleVersion.getId())
                .afterValue(JsonUtils.parseMap(JsonUtils.toJsonString(ruleVersion)))
                .reason(createReqVO.getReason()).build());
        return ruleVersion.getId();
    }

    @Override
    public BonusRuleVersionDO getRuleVersion(Long id) {
        return ruleVersionMapper.selectById(id);
    }

    @Override
    public PageResult<BonusRuleVersionDO> getRuleVersionPage(BonusRuleVersionPageReqVO pageReqVO) {
        return ruleVersionMapper.selectPage(pageReqVO);
    }

}
