package cn.sailstack.module.bonus.dal.mysql.log;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.bonus.dal.dataobject.log.BonusOperationLogDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * 奖金后台操作审计日志 Mapper
 * <p>
 * 只追加：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底。
 *
 * @author sailstack
 */
@Mapper
public interface BonusOperationLogMapper extends BaseMapperX<BonusOperationLogDO> {

    default List<BonusOperationLogDO> selectListByBiz(String bizType, Long bizId) {
        return selectList(new LambdaQueryWrapperX<BonusOperationLogDO>()
                .eq(BonusOperationLogDO::getBizType, bizType)
                .eq(BonusOperationLogDO::getBizId, bizId)
                .orderByAsc(BonusOperationLogDO::getId));
    }

}
