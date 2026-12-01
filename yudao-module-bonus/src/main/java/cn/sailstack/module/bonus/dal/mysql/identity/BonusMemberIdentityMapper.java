package cn.sailstack.module.bonus.dal.mysql.identity;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.bonus.dal.dataobject.identity.BonusMemberIdentityDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 会员奖金身份 Mapper
 *
 * @author sailstack
 */
@Mapper
public interface BonusMemberIdentityMapper extends BaseMapperX<BonusMemberIdentityDO> {

    default BonusMemberIdentityDO selectByMemberId(Long memberId) {
        return selectOne(BonusMemberIdentityDO::getMemberId, memberId);
    }

}
