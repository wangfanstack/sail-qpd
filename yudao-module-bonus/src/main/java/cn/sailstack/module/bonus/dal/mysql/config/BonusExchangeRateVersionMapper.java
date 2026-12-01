package cn.sailstack.module.bonus.dal.mysql.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.common.util.collection.CollectionUtils;
import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.bonus.controller.admin.config.vo.exchangerate.BonusExchangeRatePageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusExchangeRateVersionDO;
import com.baomidou.mybatisplus.core.conditions.query.QueryWrapper;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * PV 兑人民币换算率版本 Mapper
 * <p>
 * 只追加：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底。
 *
 * @author sailstack
 */
@Mapper
public interface BonusExchangeRateVersionMapper extends BaseMapperX<BonusExchangeRateVersionDO> {

    default PageResult<BonusExchangeRateVersionDO> selectPage(BonusExchangeRatePageReqVO reqVO) {
        return selectPage(reqVO, new LambdaQueryWrapperX<BonusExchangeRateVersionDO>()
                .betweenIfPresent(BonusExchangeRateVersionDO::getCreateTime, reqVO.getCreateTime())
                .orderByDesc(BonusExchangeRateVersionDO::getId));
    }

    /**
     * 获得当前的最大版本号；尚无版本时返回 0
     *
     * @return 最大版本号
     */
    default Integer selectMaxVersion() {
        List<Object> versions = selectObjs(new QueryWrapper<BonusExchangeRateVersionDO>()
                .select("MAX(version) AS max_version"));
        if (CollectionUtils.isAnyEmpty(versions) || versions.get(0) == null) {
            return 0;
        }
        return ((Number) versions.get(0)).intValue();
    }

}
