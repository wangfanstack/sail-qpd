package cn.sailstack.module.bonus.framework.web.config;

import cn.sailstack.framework.swagger.config.YudaoSwaggerAutoConfiguration;
import org.springdoc.core.models.GroupedOpenApi;
import org.springframework.context.annotation.Bean;
import org.springframework.context.annotation.Configuration;

/**
 * bonus 模块的 web 组件的 Configuration
 *
 * @author sailstack
 */
@Configuration(proxyBeanMethods = false)
public class BonusWebConfiguration {

    /**
     * bonus 模块的 API 分组
     */
    @Bean
    public GroupedOpenApi bonusGroupedOpenApi() {
        return YudaoSwaggerAutoConfiguration.buildGroupedOpenApi("bonus");
    }

}
