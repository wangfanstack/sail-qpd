package cn.sailstack.module.system.dal.mysql.account;

import cn.sailstack.framework.mybatis.core.mapper.BaseMapperX;
import cn.sailstack.module.system.dal.dataobject.account.SystemAccountDO;
import org.apache.ibatis.annotations.Mapper;

/**
 * 全局账号 Mapper
 *
 * @author 帆源码
 */
@Mapper
public interface SystemAccountMapper extends BaseMapperX<SystemAccountDO> {

    default SystemAccountDO selectByMobile(String mobile) {
        return selectOne(SystemAccountDO::getMobile, mobile);
    }

}
