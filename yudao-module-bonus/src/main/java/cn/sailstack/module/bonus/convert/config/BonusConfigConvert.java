package cn.sailstack.module.bonus.convert.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRateRespVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRuleRespVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionCreateReqVO;
import cn.sailstack.module.bonus.controller.admin.config.vo.ruleversion.BonusRuleVersionRespVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusExchangeRateVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusRuleVersionDO;
import org.mapstruct.Mapper;
import org.mapstruct.factory.Mappers;

/**
 * 奖金配置 Convert：商品奖金规则、PV 换算率、奖金规则版本
 *
 * @author sailstack
 */
@Mapper
public interface BonusConfigConvert {

    BonusConfigConvert INSTANCE = Mappers.getMapper(BonusConfigConvert.class);

    // ========== 商品奖金规则 ==========

    BonusProductRuleVersionDO convert(BonusProductRuleCreateReqVO bean);

    BonusProductRuleRespVO convertProductRule(BonusProductRuleVersionDO bean);

    PageResult<BonusProductRuleRespVO> convertProductRulePage(PageResult<BonusProductRuleVersionDO> page);

    // ========== PV 换算率 ==========

    BonusExchangeRateVersionDO convert(BonusExchangeRateCreateReqVO bean);

    BonusExchangeRateRespVO convertExchangeRate(BonusExchangeRateVersionDO bean);

    PageResult<BonusExchangeRateRespVO> convertExchangeRatePage(PageResult<BonusExchangeRateVersionDO> page);

    // ========== 奖金规则版本 ==========

    BonusRuleVersionDO convert(BonusRuleVersionCreateReqVO bean);

    BonusRuleVersionRespVO convertRuleVersion(BonusRuleVersionDO bean);

    PageResult<BonusRuleVersionRespVO> convertRuleVersionPage(PageResult<BonusRuleVersionDO> page);

}
