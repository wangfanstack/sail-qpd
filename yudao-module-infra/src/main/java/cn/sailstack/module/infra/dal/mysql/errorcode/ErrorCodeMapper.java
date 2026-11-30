package cn.sailstack.module.infra.dal.mysql.errorcode;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.infra.controller.admin.errorcode.vo.ErrorCodePageReqVO;
import cn.sailstack.module.infra.dal.dataobject.errorcode.ErrorCodeDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 错误码文案 Mapper
 *
 * @author Sail
 */
@Mapper
public interface ErrorCodeMapper extends BaseMapperX<ErrorCodeDO> {

    default ErrorCodeDO selectByCode(Integer code) {
        return selectOne(ErrorCodeDO::getCode, code);
    }

    default PageResult<ErrorCodeDO> selectPage(ErrorCodePageReqVO reqVO) {
        return selectPage(reqVO, new LambdaQueryWrapperX<ErrorCodeDO>()
                .eqIfPresent(ErrorCodeDO::getCode, reqVO.getCode())
                .likeIfPresent(ErrorCodeDO::getModule, reqVO.getModule())
                .likeIfPresent(ErrorCodeDO::getMessage, reqVO.getMessage())
                .orderByAsc(ErrorCodeDO::getCode));
    }

}
