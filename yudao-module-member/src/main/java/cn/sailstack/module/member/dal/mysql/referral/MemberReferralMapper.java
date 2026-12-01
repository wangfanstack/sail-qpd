package cn.sailstack.module.member.dal.mysql.referral;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.member.dal.dataobject.referral.MemberReferralDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * 会员推荐关系 Mapper
 *
 * @author sailstack
 */
@Mapper
public interface MemberReferralMapper extends BaseMapperX<MemberReferralDO> {

    default MemberReferralDO selectByMemberId(Long memberId) {
        return selectOne(MemberReferralDO::getMemberId, memberId);
    }

    /**
     * 获得推荐人的全部直推，按绑定时间升序
     *
     * @param referrerId 推荐人会员编号
     * @return 直推列表
     */
    default List<MemberReferralDO> selectListByReferrerId(Long referrerId) {
        return selectList(new LambdaQueryWrapperX<MemberReferralDO>()
                .eq(MemberReferralDO::getReferrerId, referrerId)
                .orderByAsc(MemberReferralDO::getBindTime));
    }

    /**
     * 获得推荐人的有效直推，按绑定时间升序；列表下标 + 1 即有效直推序号
     *
     * @param referrerId 推荐人会员编号
     * @return 有效直推列表
     */
    default List<MemberReferralDO> selectValidListByReferrerId(Long referrerId) {
        return selectList(new LambdaQueryWrapperX<MemberReferralDO>()
                .eq(MemberReferralDO::getReferrerId, referrerId)
                .eq(MemberReferralDO::getIsValid, true)
                .orderByAsc(MemberReferralDO::getBindTime));
    }

}
