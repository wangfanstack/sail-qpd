package cn.sailstack.module.bonus.dal.mysql.snapshot;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.bonus.dal.dataobject.snapshot.BonusOrderSnapshotDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 订单支付奖金快照 Mapper
 * <p>
 * 只追加、不可变：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底。
 *
 * @author sailstack
 */
@Mapper
public interface BonusOrderSnapshotMapper extends BaseMapperX<BonusOrderSnapshotDO> {

    default BonusOrderSnapshotDO selectByOrderId(Long orderId) {
        return selectOne(BonusOrderSnapshotDO::getOrderId, orderId);
    }

}
