package cn.sailstack.module.bonus.service.log;

import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;

/**
 * 奖金后台操作审计日志 Service 接口
 * <p>
 * 记录奖金域敏感操作（配置变更、人工调整、关系修正等）的前后值，只追加。
 *
 * @author sailstack
 */
public interface BonusOperationLogService {

    /** 业务对象类型：商品奖金规则 */
    String BIZ_TYPE_PRODUCT_RULE = "product_rule";
    /** 业务对象类型：PV 换算率 */
    String BIZ_TYPE_EXCHANGE_RATE = "exchange_rate";
    /** 业务对象类型：奖金规则版本 */
    String BIZ_TYPE_RULE_VERSION = "rule_version";

    /**
     * 记录一条操作日志
     * <p>
     * 与业务操作在同一事务内：日志写入失败则业务操作一并回滚，保证敏感操作必有留痕。
     * 操作人、操作人类型、来源 IP 未填写时自动补充（在 Web 请求内取当前登录人与客户端 IP，系统调用则为系统）。
     *
     * @param operationLog 操作日志，至少包含 action、bizType、bizId、reason
     * @return 日志编号
     */
    Long createOperationLog(BonusOperationLogDO operationLog);

}
