package cn.sailstack.module.bonus.dal.mysql.ledger;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusLedgerEntryDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 奖金账本流水 Mapper
 * <p>
 * 只追加：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底，任何继承自 BaseMapper 的
 * update / delete 调用都会被拒绝。
 *
 * @author sailstack
 */
@Mapper
public interface BonusLedgerEntryMapper extends BaseMapperX<BonusLedgerEntryDO> {

    default BonusLedgerEntryDO selectByIdempotentKey(String idempotentKey) {
        return selectOne(BonusLedgerEntryDO::getIdempotentKey, idempotentKey);
    }

    default BonusLedgerEntryDO selectByEntryNo(String entryNo) {
        return selectOne(BonusLedgerEntryDO::getEntryNo, entryNo);
    }

}
