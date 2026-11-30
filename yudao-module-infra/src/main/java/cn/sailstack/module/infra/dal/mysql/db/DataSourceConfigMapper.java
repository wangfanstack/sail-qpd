package cn.sailstack.module.infra.dal.mysql.db;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.infra.dal.dataobject.db.DataSourceConfigDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 数据源配置 Mapper
 *
 * @author Sail
 */
@Mapper
public interface DataSourceConfigMapper extends BaseMapperX<DataSourceConfigDO> {
}
