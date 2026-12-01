package cn.sailstack.module.bonus.dal.mysql.snapshot;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.bonus.dal.dataobject.snapshot.BonusOrderItemSnapshotDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * 订单明细奖金快照 Mapper
 * <p>
 * 只追加、不可变：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底。
 *
 * @author sailstack
 */
@Mapper
public interface BonusOrderItemSnapshotMapper extends BaseMapperX<BonusOrderItemSnapshotDO> {

    default List<BonusOrderItemSnapshotDO> selectListByOrderId(Long orderId) {
        return selectList(BonusOrderItemSnapshotDO::getOrderId, orderId);
    }

}
