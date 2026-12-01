package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionPageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusRuleVersionDO;
import jakarta.validation.Valid;

/**
 * 奖金规则版本 Service 接口
 * <p>
 * 每次变更新增一个版本，不提供修改与删除；订单支付时锁定当时适用的版本。
 *
 * @author sailstack
 */
public interface BonusRuleVersionService {

    /** 操作动作：新增奖金规则版本 */
    String ACTION_CREATE = "rule-version.create";

    /**
     * 新增奖金规则版本
     *
     * @param createReqVO 创建信息
     * @return 版本编号
     */
    Long createRuleVersion(@Valid BonusRuleVersionCreateReqVO createReqVO);

    /**
     * 获得奖金规则版本
     *
     * @param id 编号
     * @return 版本；不存在时为 null
     */
    BonusRuleVersionDO getRuleVersion(Long id);

    /**
     * 获得奖金规则版本分页
     *
     * @param pageReqVO 分页查询
     * @return 版本分页
     */
    PageResult<BonusRuleVersionDO> getRuleVersionPage(BonusRuleVersionPageReqVO pageReqVO);

}
