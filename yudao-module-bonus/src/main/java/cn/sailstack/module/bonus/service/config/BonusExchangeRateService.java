package cn.sailstack.module.bonus.service.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRatePageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusExchangeRateVersionDO;
import jakarta.validation.Valid;

/**
 * PV 兑人民币换算率版本 Service 接口
 * <p>
 * 每次变更新增一个版本，不提供修改与删除；订单支付时锁定当时适用的版本。
 *
 * @author sailstack
 */
public interface BonusExchangeRateService {

    /** 操作动作：新增 PV 换算率版本 */
    String ACTION_CREATE = "exchange-rate.create";

    /**
     * 新增 PV 换算率版本
     *
     * @param createReqVO 创建信息
     * @return 版本编号
     */
    Long createExchangeRate(@Valid BonusExchangeRateCreateReqVO createReqVO);

    /**
     * 获得 PV 换算率版本
     *
     * @param id 编号
     * @return 版本；不存在时为 null
     */
    BonusExchangeRateVersionDO getExchangeRate(Long id);

    /**
     * 获得 PV 换算率版本分页
     *
     * @param pageReqVO 分页查询
     * @return 版本分页
     */
    PageResult<BonusExchangeRateVersionDO> getExchangeRatePage(BonusExchangeRatePageReqVO pageReqVO);

}
