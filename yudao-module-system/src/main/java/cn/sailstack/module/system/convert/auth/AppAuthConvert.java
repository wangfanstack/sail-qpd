package cn.sailstack.module.system.convert.auth;

import cn.sailstack.module.system.api.sms.dto.code.SmsCodeUseReqDTO;
import cn.sailstack.module.system.controller.app.auth.vo.AppAuthLoginRespVO;
import cn.sailstack.module.system.controller.app.auth.vo.AppAuthSmsLoginReqVO;
import cn.sailstack.module.system.controller.app.auth.vo.AppAuthTenantRespVO;
import cn.sailstack.module.system.dal.dataobject.oauth2.OAuth2AccessTokenDO;
import cn.sailstack.module.system.dal.dataobject.tenant.TenantDO;
import org.mapstruct.Mapper;
import org.mapstruct.Mapping;
import org.mapstruct.factory.Mappers;

import java.util.List;

/**
 * APP 认证 Convert
 *
 * @author 帆源码
 */
@Mapper
public interface AppAuthConvert {

    AppAuthConvert INSTANCE = Mappers.getMapper(AppAuthConvert.class);

    @Mapping(target = "accountId", ignore = true) // 由 Service 按全局账号补充
    AppAuthLoginRespVO convert(OAuth2AccessTokenDO bean);

    @Mapping(source = "id", target = "tenantId")
    AppAuthTenantRespVO convert(TenantDO bean);

    List<AppAuthTenantRespVO> convertList(List<TenantDO> list);

    @Mapping(source = "scene", target = "scene")
    @Mapping(source = "usedIp", target = "usedIp")
    SmsCodeUseReqDTO convert(AppAuthSmsLoginReqVO reqVO, Integer scene, String usedIp);

}
