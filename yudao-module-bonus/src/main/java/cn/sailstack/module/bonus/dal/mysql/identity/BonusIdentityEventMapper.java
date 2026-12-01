package cn.sailstack.module.bonus.dal.mysql.identity;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.bonus.dal.dataobject.identity.BonusIdentityEventDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * 会员身份事件 Mapper
 * <p>
 * 只追加：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底。
 *
 * @author sailstack
 */
@Mapper
public interface BonusIdentityEventMapper extends BaseMapperX<BonusIdentityEventDO> {

    default BonusIdentityEventDO selectByIdempotentKey(String idempotentKey) {
        return selectOne(BonusIdentityEventDO::getIdempotentKey, idempotentKey);
    }

    /**
     * 获得会员的身份事件，按生效时间升序
     *
     * @param memberId 会员编号
     * @return 身份事件列表
     */
    default List<BonusIdentityEventDO> selectListByMemberId(Long memberId) {
        return selectList(new LambdaQueryWrapperX<BonusIdentityEventDO>()
                .eq(BonusIdentityEventDO::getMemberId, memberId)
                .orderByAsc(BonusIdentityEventDO::getEffectiveTime));
    }

}
