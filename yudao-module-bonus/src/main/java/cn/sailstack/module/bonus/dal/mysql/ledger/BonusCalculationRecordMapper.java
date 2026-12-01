package cn.sailstack.module.bonus.dal.mysql.ledger;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusCalculationRecordDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.Collection;
import java.util.List;

/**
 * 奖金计算记录 Mapper
 * <p>
 * 金额类字段写入后不可变，本接口不提供任何修改金额的方法；状态流转在后续阶段以带原状态条件的 CAS 方法提供。
 *
 * @author sailstack
 */
@Mapper
public interface BonusCalculationRecordMapper extends BaseMapperX<BonusCalculationRecordDO> {

    default BonusCalculationRecordDO selectByIdempotentKey(String idempotentKey) {
        return selectOne(BonusCalculationRecordDO::getIdempotentKey, idempotentKey);
    }

    default List<BonusCalculationRecordDO> selectListBySourceOrderId(Long orderId) {
        return selectList(BonusCalculationRecordDO::getSourceOrderId, orderId);
    }

    default List<BonusCalculationRecordDO> selectListByIds(Collection<Long> ids) {
        return selectList(BonusCalculationRecordDO::getId, ids);
    }

}
