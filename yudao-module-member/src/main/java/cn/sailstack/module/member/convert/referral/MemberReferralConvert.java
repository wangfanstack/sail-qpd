package cn.sailstack.module.member.convert.referral;

import cn.sailstack.module.member.api.referral.dto.MemberReferralRespDTO;
import cn.sailstack.module.member.dal.dataobject.referral.MemberReferralDO;
import org.mapstruct.Mapper;
import org.mapstruct.factory.Mappers;

import java.util.List;

/**
 * 会员推荐关系 Convert
 *
 * @author sailstack
 */
@Mapper
public interface MemberReferralConvert {

    MemberReferralConvert INSTANCE = Mappers.getMapper(MemberReferralConvert.class);

    MemberReferralRespDTO convert(MemberReferralDO bean);

    List<MemberReferralRespDTO> convertList(List<MemberReferralDO> list);

}
