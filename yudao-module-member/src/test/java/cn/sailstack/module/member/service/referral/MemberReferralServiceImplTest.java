package cn.sailstack.module.member.service.referral;

import cn.sailstack.framework.test.core.ut.BaseDbUnitTest;
import cn.sailstack.module.member.dal.dataobject.referral.MemberReferralDO;
import cn.sailstack.module.member.dal.mysql.referral.MemberReferralMapper;
import cn.sailstack.module.member.enums.MemberReferralSourceEnum;
import org.junit.jupiter.api.Test;
import org.springframework.context.annotation.Import;
import org.springframework.dao.DuplicateKeyException;
import jakarta.annotation.Resource;

import java.time.LocalDateTime;
import java.util.List;

import static org.junit.jupiter.api.Assertions.*;

/**
 * {@link MemberReferralServiceImpl} 的单元测试：推荐关系的唯一性与按绑定时间排序
 *
 * @author sailstack
 */
@Import(MemberReferralServiceImpl.class)
public class MemberReferralServiceImplTest extends BaseDbUnitTest {

    @Resource
    private MemberReferralService memberReferralService;
    @Resource
    private MemberReferralMapper memberReferralMapper;

    @Test
    public void testGetReferral_success() {
        // 构造数据
        MemberReferralDO referral = buildReferral(1024L, 1L,
                LocalDateTime.of(2026, 12, 1, 10, 0, 0));
        memberReferralMapper.insert(referral);

        // 调用并断言
        MemberReferralDO result = memberReferralService.getReferral(1024L);
        assertNotNull(result);
        assertEquals(1L, result.getReferrerId());
        assertTrue(result.getIsValid());
        assertEquals(MemberReferralSourceEnum.REGISTER.getSource(), result.getSource());
    }

    @Test
    public void testGetReferral_notExists() {
        assertNull(memberReferralService.getReferral(4096L));
    }

    @Test
    public void testInsert_duplicateMember_fail() {
        // 一名会员只能有一个推荐人：第二次绑定同一会员必须被唯一索引拒绝
        memberReferralMapper.insert(buildReferral(1024L, 1L, LocalDateTime.of(2026, 12, 1, 10, 0, 0)));

        MemberReferralDO duplicate = buildReferral(1024L, 2L, LocalDateTime.of(2026, 12, 1, 11, 0, 0));
        assertThrows(DuplicateKeyException.class, () -> memberReferralMapper.insert(duplicate));
        // 数据未被覆盖，仍是原推荐人
        assertEquals(1L, memberReferralMapper.selectByMemberId(1024L).getReferrerId());
    }

    @Test
    public void testGetValidReferralListByReferrer_orderedByBindTime_andSkipInvalid() {
        // 构造数据：有效直推乱序插入，其中一名已被标记无效
        LocalDateTime base = LocalDateTime.of(2026, 12, 1, 9, 0, 0);
        memberReferralMapper.insert(buildReferral(3L, 100L, base.plusMinutes(3)));
        memberReferralMapper.insert(buildReferral(1L, 100L, base.plusMinutes(1)));
        memberReferralMapper.insert(buildReferral(4L, 100L, base.plusMinutes(4)));
        MemberReferralDO invalid = buildReferral(2L, 100L, base.plusMinutes(2));
        invalid.setIsValid(false).setInvalidReason("重复账号").setInvalidTime(base.plusHours(1));
        memberReferralMapper.insert(invalid);
        // 其它推荐人的直推，不应混入
        memberReferralMapper.insert(buildReferral(9L, 200L, base.plusMinutes(1)));

        // 调用并断言：按绑定时间升序，且只含有效直推
        List<MemberReferralDO> list = memberReferralService.getValidReferralListByReferrer(100L);
        assertEquals(List.of(1L, 3L, 4L), list.stream().map(MemberReferralDO::getMemberId).toList());
        // 全部直推（含无效）
        List<MemberReferralDO> all = memberReferralService.getReferralListByReferrer(100L);
        assertEquals(List.of(1L, 2L, 3L, 4L), all.stream().map(MemberReferralDO::getMemberId).toList());
    }

    private MemberReferralDO buildReferral(Long memberId, Long referrerId, LocalDateTime bindTime) {
        return MemberReferralDO.builder().memberId(memberId).referrerId(referrerId).bindTime(bindTime)
                .source(MemberReferralSourceEnum.REGISTER.getSource()).isValid(true).build();
    }

}
