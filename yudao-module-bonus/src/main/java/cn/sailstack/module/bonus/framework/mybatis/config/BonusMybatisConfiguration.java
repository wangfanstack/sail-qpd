package cn.sailstack.module.bonus.framework.mybatis.config;

import cn.sailstack.module.bonus.framework.mybatis.core.BonusAppendOnlyInnerInterceptor;
import com.baomidou.mybatisplus.extension.plugins.MybatisPlusInterceptor;
import org.springframework.context.annotation.Bean;
import org.springframework.context.annotation.Configuration;
import org.springframework.context.annotation.Lazy;

/**
 * bonus 模块的 MyBatis 组件的 Configuration
 *
 * @author sailstack
 */
@Configuration(proxyBeanMethods = false)
public class BonusMybatisConfiguration {

    /**
     * 把只追加保护拦截器挂到全局的 MyBatis-Plus 拦截器链上
     * <p>
     * 显式关闭懒加载：本 Bean 没有被其它 Bean 引用，若开启全局懒加载（如单元测试）则不会被创建，
     * 只追加保护就会失效。MyBatis-Plus 在每次执行时读取内部拦截器列表，因此挂载时机不影响生效。
     *
     * @param mybatisPlusInterceptor 全局拦截器，由 yudao-spring-boot-starter-mybatis 提供
     * @return 只追加保护拦截器
     */
    @Bean
    @Lazy(false)
    public BonusAppendOnlyInnerInterceptor bonusAppendOnlyInnerInterceptor(MybatisPlusInterceptor mybatisPlusInterceptor) {
        BonusAppendOnlyInnerInterceptor interceptor = new BonusAppendOnlyInnerInterceptor();
        mybatisPlusInterceptor.addInnerInterceptor(interceptor);
        return interceptor;
    }

}
