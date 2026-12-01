package cn.sailstack.module.bonus.service.log;

import cn.sailstack.framework.common.util.servlet.ServletUtils;
import cn.sailstack.framework.security.core.util.SecurityFrameworkUtils;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.mysql.log.BonusOperationLogMapper;
import cn.sailstack.module.bonus.enums.BonusOperateResultEnum;
import cn.sailstack.module.bonus.enums.BonusOperateSourceEnum;
import lombok.extern.slf4j.Slf4j;
import org.springframework.stereotype.Service;
import org.springframework.validation.annotation.Validated;

import jakarta.annotation.Resource;

/**
 * 奖金后台操作审计日志 Service 实现类
 *
 * @author sailstack
 */
@Service
@Validated
@Slf4j
public class BonusOperationLogServiceImpl implements BonusOperationLogService {

    @Resource
    private BonusOperationLogMapper bonusOperationLogMapper;

    @Override
    public Long createOperationLog(BonusOperationLogDO operationLog) {
        // 1. 补充操作人：未显式指定时，取当前登录的后台用户；不在登录态（定时任务等）则为系统
        if (operationLog.getOperatorId() == null) {
            operationLog.setOperatorId(SecurityFrameworkUtils.getLoginUserId());
        }
        if (operationLog.getOperatorType() == null) {
            operationLog.setOperatorType(operationLog.getOperatorId() != null
                    ? BonusOperateSourceEnum.ADMIN.getSource() : BonusOperateSourceEnum.SYSTEM.getSource());
        }
        // 2. 补充来源 IP 与结果
        if (operationLog.getIp() == null) {
            operationLog.setIp(ServletUtils.getClientIP());
        }
        if (operationLog.getResult() == null) {
            operationLog.setResult(BonusOperateResultEnum.SUCCESS.getResult());
        }
        // 3. 写入（只追加）
        bonusOperationLogMapper.insert(operationLog);
        log.info("[createOperationLog][action({}) biz({}/{}) operator({}) result({})]", operationLog.getAction(),
                operationLog.getBizType(), operationLog.getBizId(), operationLog.getOperatorId(), operationLog.getResult());
        return operationLog.getId();
    }

}
