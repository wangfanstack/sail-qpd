package cn.sailstack.module.ai1.dal.mysql.knowledge;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.ai1.controller.admin.knowledge.vo.base.Ai1KnowledgeBasePageReqVO;
import cn.sailstack.module.ai1.dal.dataobject.knowledge.Ai1KnowledgeBaseDO;
import org.apache.ibatis.annotations.Mapper;

import java.util.Collection;
import java.util.List;

/**
 * AI1 知识库 Mapper
 *
 * @author 芋道源码
 */
@Mapper
public interface Ai1KnowledgeBaseMapper extends BaseMapperX<Ai1KnowledgeBaseDO> {

    default PageResult<Ai1KnowledgeBaseDO> selectPage(Ai1KnowledgeBasePageReqVO reqVO) {
        return selectPage(reqVO, new LambdaQueryWrapperX<Ai1KnowledgeBaseDO>()
                .likeIfPresent(Ai1KnowledgeBaseDO::getName, reqVO.getName())
                .eqIfPresent(Ai1KnowledgeBaseDO::getStatus, reqVO.getStatus())
                .orderByAsc(Ai1KnowledgeBaseDO::getId));
    }

    default List<Ai1KnowledgeBaseDO> selectListByStatus(Integer status) {
        return selectList(new LambdaQueryWrapperX<Ai1KnowledgeBaseDO>()
                .eq(Ai1KnowledgeBaseDO::getStatus, status)
                .orderByAsc(Ai1KnowledgeBaseDO::getId));
    }

    default Long selectCountByEmbeddingModelIds(Collection<Long> modelIds) {
        return selectCount(new LambdaQueryWrapperX<Ai1KnowledgeBaseDO>()
                .in(Ai1KnowledgeBaseDO::getEmbeddingModelId, modelIds));
    }

}
