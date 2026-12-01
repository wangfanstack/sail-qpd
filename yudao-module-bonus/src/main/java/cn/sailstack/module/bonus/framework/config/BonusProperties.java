package cn.sailstack.module.bonus.framework.config;

import lombok.Data;
import org.springframework.boot.context.properties.ConfigurationProperties;
import org.springframework.stereotype.Component;
import org.springframework.validation.annotation.Validated;

import java.time.ZoneId;

/**
 * 奖金系统的配置项：各关键任务的独立暂停开关、影子模式与业务时区
 * <p>
 * 除 shadow-mode 外所有开关默认关闭：奖金生成、解冻、周结、市场轮换在验收通过且授权启用前不得真实入账。
 * 业务时区是配置项而非硬编码，市场统计、随机轮换与周结批次统一使用同一业务时区。
 *
 * @author sailstack
 */
@Component
@ConfigurationProperties(prefix = "yudao.bonus")
@Data
@Validated
public class BonusProperties {

    /**
     * 奖金系统总开关
     */
    private Boolean enabled = false;

    /**
     * 影子模式：只计算不入账，计算记录标记为影子状态，不写账本、不动余额
     */
    private Boolean shadowMode = true;

    /**
     * 直推佣金（尊享礼包 30% / 55%）生成开关
     */
    private Boolean directBonusEnabled = false;

    /**
     * 老板增量佣金（25%）生成开关
     */
    private Boolean incrementalBonusEnabled = false;

    /**
     * 奖金解冻开关
     */
    private Boolean unfreezeEnabled = false;

    /**
     * 周结算开关
     */
    private Boolean settlementEnabled = false;

    /**
     * 市场周随机轮换开关
     */
    private Boolean rotationEnabled = false;

    /**
     * 旧分销（trade_brokerage_*）开关。关闭后 TradeBrokerageOrderHandler 不再生成与取消旧佣金，
     * 新旧两套不得同时计奖
     */
    private Boolean legacyBrokerageEnabled = false;

    /**
     * 业务时区（IANA 区域 ID）；业务周为 [周一 00:10, 下周一 00:10)，市场统计、随机轮换与周结批次统一使用
     */
    private String businessTimeZone = "Asia/Shanghai";

    /**
     * 获得业务时区
     *
     * @return 业务时区
     */
    public ZoneId getBusinessZoneId() {
        return ZoneId.of(businessTimeZone);
    }

}
