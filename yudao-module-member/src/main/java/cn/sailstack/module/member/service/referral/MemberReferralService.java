package cn.sailstack.module.member.service.referral;

import cn.sailstack.module.member.dal.dataobject.referral.MemberReferralDO;

import java.util.Collection;
import java.util.List;

/**
 * 会员推荐关系 Service 接口
 * <p>
 * 阶段 1 只提供只读查询；绑定、防环校验、后台修正与有效标记在阶段 2 实现。
 *
 * @author sailstack
 */
public interface MemberReferralService {

    /**
     * 获得会员的推荐关系
     *
     * @param memberId 会员编号
     * @return 推荐关系；没有推荐人时为 null
     */
    MemberReferralDO getReferral(Long memberId);

    /**
     * 获得会员们的推荐关系
     *
     * @param memberIds 会员编号数组
     * @return 推荐关系列表
     */
    List<MemberReferralDO> getReferralList(Collection<Long> memberIds);

    /**
     * 获得推荐人的全部直推（含无效），按绑定时间升序
     *
     * @param referrerId 推荐人会员编号
     * @return 直推列表
     */
    List<MemberReferralDO> getReferralListByReferrer(Long referrerId);

    /**
     * 获得推荐人的有效直推，按绑定时间升序；下标 + 1 即有效直推序号
     *
     * @param referrerId 推荐人会员编号
     * @return 有效直推列表
     */
    List<MemberReferralDO> getValidReferralListByReferrer(Long referrerId);

}
