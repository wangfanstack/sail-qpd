package cn.sailstack.module.infra.convert.errorcode;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.infra.controller.admin.errorcode.vo.ErrorCodeRespVO;
import cn.sailstack.module.infra.controller.admin.errorcode.vo.ErrorCodeSaveReqVO;
import cn.sailstack.module.infra.dal.dataobject.errorcode.ErrorCodeDO;
import org.mapstruct.Mapper;
import org.mapstruct.factory.Mappers;

@Mapper
public interface ErrorCodeConvert {

    ErrorCodeConvert INSTANCE = Mappers.getMapper(ErrorCodeConvert.class);

    ErrorCodeDO convert(ErrorCodeSaveReqVO bean);

    ErrorCodeRespVO convert(ErrorCodeDO bean);

    PageResult<ErrorCodeRespVO> convertPage(PageResult<ErrorCodeDO> page);

}
