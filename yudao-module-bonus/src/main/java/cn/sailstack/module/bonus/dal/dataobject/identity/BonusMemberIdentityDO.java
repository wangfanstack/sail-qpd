package cn.sailstack.module.bonus.dal.dataobject.identity;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import lombok.*;

import java.time.LocalDateTime;

/**
 * 会员奖金身份 DO：会员当前的奖金身份
 * <p>
 * 便于查询的当前态；身份的事实来源是 {@link BonusIdentityEventDO}（只追加的事件表）。
 * 同一团队分支可以有多位老板，身份按会员个人记录，不按市场名额判定。
 *
 * @author sailstack
 */
@TableName("bonus_member_identity")
@KeySequence("bonus_member_identity_seq") // 用于 Oracle、PostgreSQL、Kingbase、DB2、H2 数据库的主键自增。如果是 MySQL 等数据库，可不写。
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusMemberIdentityDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 会员编号
     *
     * 关联 member_user 的 id 编号
     */
    private Long memberId;
    /**
     * 身份
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusIdentityTypeEnum}
     */
    private Integer identity;
    /**
     * 取得分销员身份的时间
     */
    private LocalDateTime distributorTime;
    /**
     * 晋升老板的时间；即增量奖资格生效时间
     */
    private LocalDateTime bossTime;
    /**
     * 晋升时适用的奖金规则版本
     *
     * 关联 bonus_rule_version 的 id 编号
     */
    private Long ruleVersionId;
    /**
     * 乐观锁版本号
     */
    private Integer version;

}
