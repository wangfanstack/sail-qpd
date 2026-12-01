package cn.sailstack.module.member.api.referral.dto;

import lombok.Data;

import java.time.LocalDateTime;

/**
 * 会员推荐关系 Response DTO
 * <p>
 * 提供给奖金系统计算有效直推序号与增量奖归属；只包含关系与有效性信息，不暴露会员主档。
 *
 * @author sailstack
 */
@Data
public class MemberReferralRespDTO {

    /**
     * 被推荐会员编号
     */
    private Long memberId;
    /**
     * 推荐人会员编号
     */
    private Long referrerId;
    /**
     * 推荐关系绑定时间
     */
    private LocalDateTime bindTime;
    /**
     * 来源
     *
     * 枚举 MemberReferralSourceEnum
     */
    private Integer source;
    /**
     * 是否有效直推
     */
    private Boolean isValid;
    /**
     * 无效原因
     */
    private String invalidReason;
    /**
     * 标记无效的时间
     */
    private LocalDateTime invalidTime;

}
