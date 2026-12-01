package cn.sailstack.module.member.service.referral;

import cn.sailstack.module.member.dal.dataobject.referral.MemberReferralDO;
import cn.sailstack.module.member.dal.mysql.referral.MemberReferralMapper;
import lombok.extern.slf4j.Slf4j;
import org.springframework.stereotype.Service;
import org.springframework.validation.annotation.Validated;

import jakarta.annotation.Resource;
import java.util.Collection;
import java.util.List;

/**
 * 会员推荐关系 Service 实现类
 *
 * @author sailstack
 */
@Service
@Validated
@Slf4j
public class MemberReferralServiceImpl implements MemberReferralService {

    @Resource
    private MemberReferralMapper memberReferralMapper;

    @Override
    public MemberReferralDO getReferral(Long memberId) {
        return memberReferralMapper.selectByMemberId(memberId);
    }

    @Override
    public List<MemberReferralDO> getReferralList(Collection<Long> memberIds) {
        return memberReferralMapper.selectList(MemberReferralDO::getMemberId, memberIds);
    }

    @Override
    public List<MemberReferralDO> getReferralListByReferrer(Long referrerId) {
        return memberReferralMapper.selectListByReferrerId(referrerId);
    }

    @Override
    public List<MemberReferralDO> getValidReferralListByReferrer(Long referrerId) {
        return memberReferralMapper.selectValidListByReferrerId(referrerId);
    }

}
