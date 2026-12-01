package cn.sailstack.module.bonus.dal.mysql.ledger;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.bonus.dal.dataobject.ledger.BonusAccountDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 会员奖金账户 Mapper
 *
 * @author sailstack
 */
@Mapper
public interface BonusAccountMapper extends BaseMapperX<BonusAccountDO> {

    default BonusAccountDO selectByMemberId(Long memberId) {
        return selectOne(BonusAccountDO::getMemberId, memberId);
    }

}
