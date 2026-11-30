package cn.sailstack.module.ai1.dal.mysql.knowledge;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.ai1.controller.admin.knowledge.vo.knowledge.AiKnowledgePageReqVO;
import cn.sailstack.module.ai1.dal.dataobject.knowledge.AiKnowledgeDO;
import com.baomidou.mybatisplus.core.conditions.update.LambdaUpdateWrapper;
import org.apache.ibatis.annotations.Mapper;

import java.util.List;

/**
 * AI 知识库 Mapper
 *
 * @author xiaoxin
 */
@Mapper
public interface AiKnowledgeMapper extends BaseMapperX<AiKnowledgeDO> {

    default PageResult<AiKnowledgeDO> selectPage(AiKnowledgePageReqVO pageReqVO) {
        return selectPage(pageReqVO, new LambdaQueryWrapperX<AiKnowledgeDO>()
                .likeIfPresent(AiKnowledgeDO::getName, pageReqVO.getName())
                .eqIfPresent(AiKnowledgeDO::getStatus, pageReqVO.getStatus())
                .eqIfPresent(AiKnowledgeDO::getPublicStatus, pageReqVO.getPublicStatus())
                .eqIfPresent(AiKnowledgeDO::getUserId, pageReqVO.getUserId())
                .betweenIfPresent(AiKnowledgeDO::getCreateTime, pageReqVO.getCreateTime())
                .orderByDesc(AiKnowledgeDO::getId));
    }

    default List<AiKnowledgeDO> selectListByStatusAndOwnerOrPublic(Integer status, Long userId) {
        return selectList(new LambdaQueryWrapperX<AiKnowledgeDO>()
                .eq(AiKnowledgeDO::getStatus, status)
                .eq(userId == null, AiKnowledgeDO::getPublicStatus, true)
                .and(userId != null, w -> w.eq(AiKnowledgeDO::getPublicStatus, true).or()
                        .eq(AiKnowledgeDO::getUserId, userId))
                .orderByDesc(AiKnowledgeDO::getId));
    }

    default void updateNullableFields(AiKnowledgeDO knowledge) {
        update(null, new LambdaUpdateWrapper<AiKnowledgeDO>()
                .eq(AiKnowledgeDO::getId, knowledge.getId())
                .set(AiKnowledgeDO::getDescription, knowledge.getDescription())
                .set(AiKnowledgeDO::getAvatar, knowledge.getAvatar())
                .set(AiKnowledgeDO::getRerankModelId, knowledge.getRerankModelId())
                .set(AiKnowledgeDO::getRerankModel, knowledge.getRerankModel())
                .set(AiKnowledgeDO::getOcrModelId, knowledge.getOcrModelId()));
    }

    default List<AiKnowledgeDO> selectListByStatus(Integer status) {
        return selectList(AiKnowledgeDO::getStatus, status);
    }

    default Long selectCountByModelId(Long modelId) {
        return selectCount(new LambdaQueryWrapperX<AiKnowledgeDO>()
                .and(w -> w.eq(AiKnowledgeDO::getEmbeddingModelId, modelId).or()
                        .eq(AiKnowledgeDO::getRerankModelId, modelId).or()
                        .eq(AiKnowledgeDO::getOcrModelId, modelId)));
    }

}
