package cn.sailstack.module.bonus.framework.mybatis.core;

import cn.sailstack.module.bonus.dal.dataobject.config.BonusExchangeRateVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.identity.BonusIdentityEventDO;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusLedgerEntryDO;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import cn.sailstack.module.bonus.dal.dataobject.snapshot.BonusOrderItemSnapshotDO;
import cn.sailstack.module.bonus.dal.dataobject.snapshot.BonusOrderSnapshotDO;
import cn.sailstack.module.bonus.dal.mysql.config.BonusExchangeRateVersionMapper;
import cn.sailstack.module.bonus.dal.mysql.config.BonusProductRuleVersionMapper;
import cn.sailstack.module.bonus.dal.mysql.config.BonusRuleVersionMapper;
import cn.sailstack.module.bonus.dal.mysql.identity.BonusIdentityEventMapper;
import cn.sailstack.module.bonus.dal.mysql.ledger.BonusLedgerEntryMapper;
import cn.sailstack.module.bonus.dal.mysql.log.BonusOperationLogMapper;
import cn.sailstack.module.bonus.dal.mysql.snapshot.BonusOrderItemSnapshotMapper;
import cn.sailstack.module.bonus.dal.mysql.snapshot.BonusOrderSnapshotMapper;
import com.baomidou.mybatisplus.extension.plugins.inner.InnerInterceptor;
import org.apache.ibatis.executor.Executor;
import org.apache.ibatis.mapping.MappedStatement;
import org.apache.ibatis.mapping.SqlCommandType;

import java.util.Map;
import java.util.Set;
import java.util.stream.Collectors;

import static cn.sailstack.framework.common.exception.util.ServiceExceptionUtils.exception;
import static cn.sailstack.module.bonus.enums.ErrorCodeConstants.APPEND_ONLY_TABLE_FORBIDDEN;

/**
 * 只追加表保护拦截器：对账务类只追加表的任何 UPDATE / DELETE 直接抛错
 * <p>
 * 保护的表（写入后只能查询，历史不可覆盖、不可删除）：
 * <ul>
 *     <li>{@link BonusLedgerEntryDO 账本流水}：冲正只能追加负数流水</li>
 *     <li>{@link BonusOrderSnapshotDO 订单支付快照}、{@link BonusOrderItemSnapshotDO 明细快照}：支付时锁定，不可变</li>
 *     <li>{@link BonusIdentityEventDO 身份事件}：撤销也是新增事件</li>
 *     <li>{@link BonusProductRuleVersionDO 商品奖金规则}、{@link BonusExchangeRateVersionDO PV 换算率}、
 *     {@link BonusRuleVersionDO 奖金规则}：只新增版本，不覆盖历史</li>
 *     <li>{@link BonusOperationLogDO 操作审计日志}</li>
 * </ul>
 * 奖金计算记录不在此列：它需要状态流转（冻结 → 已解冻 → 已结算），金额类字段由业务层保证不变。
 * BaseMapper 天生带有 update / delete 方法，仅靠「不调用」无法约束，因此在 MyBatis-Plus 的更新钩子里统一拦截。
 * <p>
 * 抛出的是 {@link cn.sailstack.framework.common.exception.ServiceException}；由于拦截发生在 SQL 执行之前，
 * 经 MyBatis 执行器向外传递时会被包装为 MyBatisSystemException，调用方需沿 cause 链读取业务异常。
 * 本拦截是防止误调用的最后一道防线，不是业务异常路径。
 *
 * @author sailstack
 */
public class BonusAppendOnlyInnerInterceptor implements InnerInterceptor {

    /**
     * 只追加表对应的 Mapper，key 为 Mapper 全限定名，value 为表名
     */
    private static final Map<String, String> APPEND_ONLY_MAPPERS = Map.of(
            BonusLedgerEntryMapper.class.getName(), "bonus_ledger_entry",
            BonusOrderSnapshotMapper.class.getName(), "bonus_order_snapshot",
            BonusOrderItemSnapshotMapper.class.getName(), "bonus_order_item_snapshot",
            BonusIdentityEventMapper.class.getName(), "bonus_identity_event",
            BonusProductRuleVersionMapper.class.getName(), "bonus_product_rule_version",
            BonusExchangeRateVersionMapper.class.getName(), "bonus_exchange_rate_version",
            BonusRuleVersionMapper.class.getName(), "bonus_rule_version",
            BonusOperationLogMapper.class.getName(), "bonus_operation_log");

    /**
     * 获得受保护的表名集合，供单测与文档核对
     *
     * @return 表名集合
     */
    public static Set<String> getAppendOnlyTables() {
        return APPEND_ONLY_MAPPERS.values().stream().collect(Collectors.toUnmodifiableSet());
    }

    @Override
    public boolean willDoUpdate(Executor executor, MappedStatement ms, Object parameter) {
        SqlCommandType commandType = ms.getSqlCommandType();
        if (commandType != SqlCommandType.UPDATE && commandType != SqlCommandType.DELETE) {
            return true;
        }
        // MappedStatement 的 id 形如 com.xxx.XxxMapper.updateById，取到 Mapper 类名为命名空间
        String namespace = ms.getId().substring(0, ms.getId().lastIndexOf('.'));
        String tableName = APPEND_ONLY_MAPPERS.get(namespace);
        if (tableName != null) {
            throw exception(APPEND_ONLY_TABLE_FORBIDDEN, tableName);
        }
        return true;
    }

}
