package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRulePageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import jakarta.validation.Valid;

/**
 * 商品奖金规则 Service 接口
 * <p>
 * 每次变更新增一个版本，不提供修改与删除；历史版本只读，订单支付时锁定当时适用的版本。
 *
 * @author sailstack
 */
public interface BonusProductRuleService {

    /** 操作动作：新增商品奖金规则版本 */
    String ACTION_CREATE = "product-rule.create";

    /**
     * 新增商品奖金规则版本
     * <p>
     * 版本号在同一 SKU 内递增（最大版本 + 1）；并写入操作审计日志。
     *
     * @param createReqVO 创建信息
     * @return 版本编号
     */
    Long createProductRule(@Valid BonusProductRuleCreateReqVO createReqVO);

    /**
     * 获得商品奖金规则版本
     *
     * @param id 编号
     * @return 规则版本；不存在时为 null
     */
    BonusProductRuleVersionDO getProductRule(Long id);

    /**
     * 获得商品奖金规则版本分页
     *
     * @param pageReqVO 分页查询
     * @return 规则版本分页
     */
    PageResult<BonusProductRuleVersionDO> getProductRulePage(BonusProductRulePageReqVO pageReqVO);

}
