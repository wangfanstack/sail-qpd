package cn.sailstack.module.bonus.dal.mysql.config;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.common.util.collection.CollectionUtils;
import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.bonus.controller.admin.config.vo.productrule.BonusProductRulePageReqVO;
import cn.sailstack.module.bonus.dal.dataobject.config.BonusProductRuleVersionDO;
import com.baomidou.mybatisplus.core.conditions.query.QueryWrapper;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * 商品奖金规则版本 Mapper
 * <p>
 * 只追加：本接口只提供查询方法，不提供更新与删除；运行时由只追加拦截器兜底。
 *
 * @author sailstack
 */
@Mapper
public interface BonusProductRuleVersionMapper extends BaseMapperX<BonusProductRuleVersionDO> {

    default PageResult<BonusProductRuleVersionDO> selectPage(BonusProductRulePageReqVO reqVO) {
        return selectPage(reqVO, new LambdaQueryWrapperX<BonusProductRuleVersionDO>()
                .eqIfPresent(BonusProductRuleVersionDO::getSpuId, reqVO.getSpuId())
                .eqIfPresent(BonusProductRuleVersionDO::getSkuId, reqVO.getSkuId())
                .eqIfPresent(BonusProductRuleVersionDO::getIsGiftPackage, reqVO.getIsGiftPackage())
                .betweenIfPresent(BonusProductRuleVersionDO::getCreateTime, reqVO.getCreateTime())
                .orderByDesc(BonusProductRuleVersionDO::getId));
    }

    /**
     * 获得 SKU 当前的最大版本号；尚无版本时返回 0
     *
     * @param skuId SKU 编号；0 表示 SPU 默认规则
     * @return 最大版本号
     */
    default Integer selectMaxVersionBySkuId(Long skuId) {
        List<Object> versions = selectObjs(new QueryWrapper<BonusProductRuleVersionDO>()
                .select("MAX(version) AS max_version")
                .eq("sku_id", skuId));
        if (CollectionUtils.isAnyEmpty(versions) || versions.get(0) == null) {
            return 0;
        }
        return ((Number) versions.get(0)).intValue();
    }

    default List<BonusProductRuleVersionDO> selectListBySpuId(Long spuId) {
        return selectList(new LambdaQueryWrapperX<BonusProductRuleVersionDO>()
                .eq(BonusProductRuleVersionDO::getSpuId, spuId));
    }

}
