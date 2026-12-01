package cn.sailstack.module.member.api.referral;

import cn.sailstack.module.member.api.referral.dto.MemberReferralRespDTO;
import cn.sailstack.module.member.convert.referral.MemberReferralConvert;
import cn.sailstack.module.member.service.referral.MemberReferralService;
import org.springframework.stereotype.Service;
import org.springframework.validation.annotation.Validated;

import jakarta.annotation.Resource;
import java.util.Collection;
import java.util.List;

/**
 * 会员推荐关系 API 实现类
 *
 * @author sailstack
 */
@Service
@Validated
public class MemberReferralApiImpl implements MemberReferralApi {

    @Resource
    private MemberReferralService memberReferralService;

    @Override
    public MemberReferralRespDTO getReferral(Long memberId) {
        return MemberReferralConvert.INSTANCE.convert(memberReferralService.getReferral(memberId));
    }

    @Override
    public List<MemberReferralRespDTO> getReferralList(Collection<Long> memberIds) {
        return MemberReferralConvert.INSTANCE.convertList(memberReferralService.getReferralList(memberIds));
    }

    @Override
    public List<MemberReferralRespDTO> getValidReferralListByReferrer(Long referrerId) {
        return MemberReferralConvert.INSTANCE.convertList(memberReferralService.getValidReferralListByReferrer(referrerId));
    }

}
