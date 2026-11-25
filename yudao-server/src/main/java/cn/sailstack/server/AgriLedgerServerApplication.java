package cn.sailstack.server;

import org.springframework.boot.SpringApplication;
import org.springframework.boot.autoconfigure.SpringBootApplication;

/**
 * 项目的启动类
 *
 * @author 帆源码
 */
@SpringBootApplication(scanBasePackages = {"${yudao.info.base-package}.server", "${yudao.info.base-package}.module"})
public class AgriLedgerServerApplication {

    public static void main(String[] args) {

        SpringApplication.run(AgriLedgerServerApplication.class, args);
    }

}
