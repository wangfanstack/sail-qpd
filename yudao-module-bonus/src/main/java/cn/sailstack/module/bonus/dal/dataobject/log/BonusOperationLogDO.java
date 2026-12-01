package cn.sailstack.module.bonus.dal.dataobject.log;

import cn.sailstack.framework.tenant.core.db.TenantBaseDO;
import com.baomidou.mybatisplus.annotation.KeySequence;
import com.baomidou.mybatisplus.annotation.TableField;
import com.baomidou.mybatisplus.annotation.TableId;
import com.baomidou.mybatisplus.annotation.TableName;
import com.baomidou.mybatisplus.extension.handlers.JacksonTypeHandler;
import lombok.*;

import java.util.Map;

/**
 * 奖金后台操作审计日志 DO
 * <p>
 * 只追加。记录奖金域敏感操作（配置变更、人工调整、关系修正等）的前后值，供财务审计追溯；
 * 与 system_operate_log 的区别是本表专用于奖金域并保存业务前后值。
 *
 * @author sailstack
 */
@TableName(value = "bonus_operation_log", autoResultMap = true)
@KeySequence("bonus_operation_log_seq")
@Data
@EqualsAndHashCode(callSuper = true)
@ToString(callSuper = true)
@Builder
@NoArgsConstructor
@AllArgsConstructor
public class BonusOperationLogDO extends TenantBaseDO {

    /**
     * 主键ID
     */
    @TableId
    private Long id;
    /**
     * 操作人编号；后台用户 system_users 的 id 编号，系统自动为空
     */
    private Long operatorId;
    /**
     * 操作人类型
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusOperateSourceEnum}
     */
    private Integer operatorType;
    /**
     * 操作动作；如 product-rule.create
     */
    private String action;
    /**
     * 业务对象类型；如 product_rule
     */
    private String bizType;
    /**
     * 业务对象编号
     */
    private Long bizId;
    /**
     * 操作前值；新增时为空
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private Map<String, Object> beforeValue;
    /**
     * 操作后值
     */
    @TableField(typeHandler = JacksonTypeHandler.class)
    private Map<String, Object> afterValue;
    /**
     * 操作原因
     */
    private String reason;
    /**
     * 结果
     *
     * 枚举 {@link cn.sailstack.module.bonus.enums.BonusOperateResultEnum}
     */
    private Integer result;
    /**
     * 操作来源 IP
     */
    private String ip;
    /**
     * 备注
     */
    private String remark;

}
