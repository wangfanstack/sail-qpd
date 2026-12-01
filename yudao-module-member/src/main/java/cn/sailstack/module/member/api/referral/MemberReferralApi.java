package cn.sailstack.module.member.api.referral;

import cn.sailstack.module.member.api.referral.dto.MemberReferralRespDTO;

import java.util.Collection;
import java.util.List;

/**
 * 会员推荐关系 API 接口
 * <p>
 * 供奖金系统读取「谁推荐了谁」；绑定与修正入口在阶段 2 提供。
 *
 * @author sailstack
 */
public interface MemberReferralApi {

    /**
     * 获得会员的推荐关系
     *
     * @param memberId 会员编号
     * @return 推荐关系；没有推荐人时为 null
     */
    MemberReferralRespDTO getReferral(Long memberId);

    /**
     * 获得会员们的推荐关系
     *
     * @param memberIds 会员编号数组
     * @return 推荐关系列表
     */
    List<MemberReferralRespDTO> getReferralList(Collection<Long> memberIds);

    /**
     * 获得推荐人的有效直推，按绑定时间升序；下标 + 1 即有效直推序号
     *
     * @param referrerId 推荐人会员编号
     * @return 有效直推列表
     */
    List<MemberReferralRespDTO> getValidReferralListByReferrer(Long referrerId);

}
