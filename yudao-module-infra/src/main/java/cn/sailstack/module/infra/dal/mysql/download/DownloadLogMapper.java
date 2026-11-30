package cn.sailstack.module.infra.dal.mysql.download;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.framework.mybatis.core.query.LambdaQueryWrapperX;
import cn.sailstack.module.infra.controller.admin.download.vo.download.DownloadLogPageReqVO;
import cn.sailstack.module.infra.dal.dataobject.download.DownloadLogDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 下载中心审计日志 Mapper
 *
 * @author Sail
 */
@Mapper
public interface DownloadLogMapper extends BaseMapperX<DownloadLogDO> {

    default PageResult<DownloadLogDO> selectPage(DownloadLogPageReqVO reqVO) {
        return selectPage(reqVO, new LambdaQueryWrapperX<DownloadLogDO>()
                .eqIfPresent(DownloadLogDO::getTaskId, reqVO.getTaskId())
                .eqIfPresent(DownloadLogDO::getAction, reqVO.getAction())
                .betweenIfPresent(DownloadLogDO::getCreateTime, reqVO.getCreateTime())
                .orderByDesc(DownloadLogDO::getId));
    }

}
