package cn.sailstack.module.ai1.dal.mysql.creation.drama;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.ai1.dal.dataobject.creation.drama.AiDramaMotionReferenceDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * AI 短剧动作参考 Mapper
 *
 * @author 芋道源码
 */
@Mapper
public interface AiDramaMotionReferenceMapper extends BaseMapperX<AiDramaMotionReferenceDO> {

    default List<AiDramaMotionReferenceDO> selectListByProjectId(Long projectId) {
        return selectList(new LambdaQueryWrapperX<AiDramaMotionReferenceDO>()
                .eq(AiDramaMotionReferenceDO::getProjectId, projectId)
                .orderByDesc(AiDramaMotionReferenceDO::getId));
    }

    default int deleteByProjectId(Long projectId) {
        return delete(AiDramaMotionReferenceDO::getProjectId, projectId);
    }

}
