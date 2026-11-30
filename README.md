# yudao-pro

帆快速开发平台后端。基于 [ruoyi-vue-pro](https://github.com/YunaiV/ruoyi-vue-pro)（芋道源码）脚手架二次演化的**单体多模块 Maven 工程**（非微服务、无 Spring Cloud），以「系统管理 + 基础设施」两个模块为底座，业务模块按需引入。

- 包名与 groupId：`cn.sailstack`（模块代码在 `cn.sailstack.module.*`，框架代码在 `cn.sailstack.framework.*`）
- 版本：`${revision}` = `2026.09-SNAPSHOT`，由 flatten-maven-plugin 统一管理，模块版本不改写
- 多租户默认开启（`yudao.tenant.enable: true`）
- AI 辅助开发规范见下文 [Skill 知识体系](#-skill-知识体系)；排查实现时以 `yudao-module-system` 的 dept / user 域为标准参考样例

## 技术栈

| 分类 | 选型 | 版本 |
| --- | --- | --- |
| 语言 / 运行时 | Java（编译目标 17；Docker 镜像运行时 JRE 21） | 17 |
| 核心框架 | Spring Boot | 3.5.15 |
| ORM | MyBatis-Plus（含 mybatis-plus-join），连接池 HikariCP | 3.5.17 / 1.5.9 |
| 缓存 / 分布式锁 | Redis + Redisson（Lock4j） | Redisson 4.7.0 / Lock4j 2.2.7 |
| 定时任务 | Quartz（test / prod 启用，dev 不启用） | — |
| 对象转换 | `BeanUtils.toBean`（简单转换）、MapStruct（复杂转换） | MapStruct 1.6.3 |
| 接口文档 | springdoc-openapi + Scalar UI（不引入 Swagger UI / Knife4j） | 2.8.17 / Scalar 0.6.67 |
| 工具库 | Hutool、Guava、Commons Lang3 | Hutool 5.8.48 |
| 构建 | Maven 多模块 + flatten-maven-plugin | flatten 1.7.2 |

## 模块结构

```plain
yudao-server                  启动模块（打包产物 yudao-server.jar）
├─ yudao-module-system         系统管理：用户 / 角色 / 部门 / 岗位 / 租户 / 菜单 / 字典 / 短信 / 邮件 / 通知 / OAuth2 / 社交登录
│  └─ yudao-module-infra       基础设施：文件 / 配置 / 代码生成 / 定时任务 / API 日志 / Redis 监控
├─ yudao-module-member         会员
├─ yudao-module-pay            支付
├─ yudao-module-mall           商城（product / trade / promotion / statistics 子模块）
├─ yudao-module-im             即时通讯
├─ yudao-module-ai             AI 大模型
├─ yudao-module-ai1-springai   AI Agent
├─ yudao-framework             yudao-common + 14 个 starter（mybatis、redis、web、security、websocket、monitor、
│                              protection、job、mq、excel、biz-tenant、biz-data-permission、biz-ip、test）
└─ yudao-dependencies          BOM，统一依赖版本
```

- **已引入**：`yudao-server/pom.xml` 只依赖 system、infra。
- **已构建、未引入**：member、pay、mall、im、ai、ai1 参与构建，代码在仓库中；使用前需先在 `yudao-server/pom.xml` 中引入。
- **保持注释**：根 `pom.xml` 中 bpm / report / mp / crm / erp / iot / mes / wms / hrm / fms / pms / oa 保持注释停用（目录不存在），不要随意重新启用。

## 模块内部分层约定

每个业务模块（`cn.sailstack.module.<模块名>`）固定布局：

```plain
api/            跨模块门面：XxxApi + XxxApiImpl + dto/
controller/
  admin/<域>/   管理端控制器 + vo/（XxxSaveReqVO / XxxPageReqVO / XxxRespVO 等）
  app/<域>/     用户端控制器（类名加 App 前缀，如 AppDictDataController）
service/<域>/   XxxService 接口 + XxxServiceImpl 实现
dal/
  dataobject/   XxxDO（继承 BaseDO 或 TenantBaseDO）
  mysql/        XxxMapper extends BaseMapperX<XxxDO>
  redis/        RedisKeyConstants 缓存 key
convert/<域>/   XxxConvert（MapStruct，用于复杂转换）
enums/          含 ErrorCodeConstants.java（错误码数字分段管理）
framework/      模块内 Spring 配置与各类 framework 扩展
```

- 跨模块调用必须走被调方 `api` 包（`XxxApi` 接口 + `XxxApiImpl` + `dto/XxxRespDTO`），禁止直接注入其他模块的 Service / Mapper。
- URL 前缀按包路径自动映射（`WebProperties`）：`controller.admin.**` → `/admin-api`，`controller.app.**` → `/app-api`。
- 标准调用链：`Controller → Service/ServiceImpl → Mapper → DO`。
- 接口统一返回 `CommonResult<T>`，分页统一 `PageParam` / `PageResult`。
- 领域对象（DO / DTO / VO / Query 等）按实际业务边界选用，不追求类型齐全。

## 快速开始

### 环境要求

JDK 17+、Maven 3.6+、MySQL 8.x、Redis 5+。

### 构建与运行

```bash
# 构建（与 CI 一致的命令，跳过测试）
mvn clean package -Dmaven.test.skip=true

# 切换 profile（默认 dev）
mvn clean package -P test
mvn clean package -P prod

# 运行（dev profile；启动前先设置环境变量 AGRI4J_MONITOR_USERNAME、AGRI4J_MONITOR_PASSWORD）
java -jar yudao-server/target/yudao-server.jar
```

> `yudao-server/src/test/java/cn/sailstack/ProjectReactor.java` 是工程改名工具，不是单元测试；跳过测试编译的构建命令不会编译它。

### 数据库准备

全量 SQL 脚本位于 `script/sql/`：

- `ruoyi-vue-pro.sql`：业务表与基础数据
- `quartz.sql`：Quartz 表结构，启用定时任务的 test / prod 环境需手动创建

dev 环境默认连接（见 `yudao-server/src/main/resources/application-dev.yaml`，可按需修改）：

- MySQL：`127.0.0.1:3306/yudao`
- Redis：`127.0.0.1:6379`，database 2

### 访问入口（dev，端口 8800）

| 入口 | 地址 | 说明 |
| --- | --- | --- |
| API 文档（Scalar UI） | <http://127.0.0.1:8800/scalar> | 需认证（账号见 Spring Boot Admin 行）；分组：全部 / System 系统 / Infra 基础设施 |
| OpenAPI JSON | <http://127.0.0.1:8800/v3/api-docs/all> | springdoc 提供；另有 `/v3/api-docs/system`、`/v3/api-docs/infra`，同样需认证 |
| 管理端 API | `/admin-api/**` | `controller.admin` 包自动映射前缀 |
| 用户端 API | `/app-api/**` | `controller.app` 包自动映射前缀 |
| Actuator | `/actuator` | 需认证；dev 暴露 prometheus 端点 |
| Spring Boot Admin | `/admin` | 管理端、Actuator、接口文档共用一套独立的登录账号，经 `AGRI4J_MONITOR_USERNAME` / `AGRI4J_MONITOR_PASSWORD` 注入；dev 环境这两个变量没有默认值，启动前必须设置 |
| WebSocket | `/infra/ws` | 消息经 Redis 广播 |

## Profile 与配置

配置文件：`yudao-server/src/main/resources/application{,-dev,-test,-prod}.yaml`。Maven profile（dev / test / prod，默认 dev）经 `@spring.profiles.active@` 注入。

| | dev（默认） | test | prod |
| --- | --- | --- | --- |
| 端口 | 8800 | 8800 | 18800 |
| 数据源 | 本地 `127.0.0.1:3306/yudao` | `${DB_URL:…}`，支持部署目录 `.env` 注入 | `${DB_URL}` 等环境变量，**全部必填** |
| Redis | `127.0.0.1:6379` db 2 | `${REDIS_HOST:127.0.0.1}` 等带默认值 | `${REDIS_HOST}` 等，**全部必填** |
| Quartz | 不启用 | 启用（表结构需手动创建） | 启用（表结构需手动创建） |
| 接口文档（springdoc / Scalar） | 开启 | 开启 | 关闭 |
| 日志目录 | `./logs` | `${user.home}/logs` | `${user.home}/logs` |

- prod 必填环境变量：`DB_URL`、`DB_USERNAME`、`DB_PASSWORD`、`REDIS_HOST`、`REDIS_PORT`、`REDIS_PASSWORD`。
- 其他经环境变量注入的配置项：`AGRI4J_MONITOR_USERNAME` / `AGRI4J_MONITOR_PASSWORD`（监控凭据）、`AGRI4J_API_ENCRYPT_REQUEST_KEY` / `AGRI4J_API_ENCRYPT_RESPONSE_KEY`（API 加密，默认关闭）。生产凭据一律通过最小权限的 secret 引用注入，不落盘、不进代码库。

## 测试

- JUnit 5；基类在 `yudao-framework/yudao-spring-boot-starter-test`：`BaseDbUnitTest`（H2 内存库）、`BaseDbAndRedisUnitTest`、`BaseRedisUnitTest`（jedis-mock）、`BaseMockitoUnitTest`（纯 Mockito）。
- 写法：`@Import` 导入被测 Service，`@MockitoBean` 打桩依赖，`RandomUtils.randomPojo` 造数，`@Sql("/sql/clean.sql")` 清理。
- 运行单模块测试：

```bash
mvn test -pl yudao-module-system -am
```

> CI（`.github/workflows/maven.yml`，push 到 master 触发，JDK 17 temurin）构建命令带 `-Dmaven.test.skip=true`，**「构建通过」不等于「测试通过」**。

## Docker 与部署

- 镜像：`yudao-server/Dockerfile`，基础镜像 `eclipse-temurin:21-jre`（编译目标仍为 Java 17），`TZ=Asia/Shanghai`，`JAVA_OPTS` 可通过 `-e` 覆盖。
- 编排：`script/docker-compose/docker-compose.yml`（mysql:8.4 + redis:7.4 + server + nginx），用法见 `script/docker-compose/README.md`。
- 裸机部署脚本：`script/shell/deploy.sh`（备份 → 停止 → 上传 jar → 启动 → 健康检查）。

> 当前脚本与应用配置存在两处不一致，使用前需自行调整：
> 1. `Dockerfile` 的 `EXPOSE`、`deploy.sh` 的健康检查按 **48080** 编排，而应用端口为 dev / test **8800**、prod **18800**；
> 2. docker-compose 挂载的 `sql/mysql/ruoyi-vue-pro.sql`、`sql/mysql/quartz.sql` 与仓库现有的 `script/sql/*.sql` 路径不一致，mysql 容器自动初始化会失败。

## Skill 知识体系

本仓库内置一套 AI 辅助开发知识库：在提示词中指定目标模块名，Claude Code 等 AI 编程工具会自动加载对应的规范与模块文档，生成符合项目标准的 SQL → DO → Mapper → Convert → Service → Controller 代码。

| 层 | 路径 | 说明 |
| --- | --- | --- |
| 索引层 | [CLAUDE.md](CLAUDE.md) | AI 自动加载的规范总索引（场景、设计规范、设计模式、速查） |
| 规范层 | [skills/](skills/) | 数据库 / 实体类 / API / CRUD / 编码规范 5 套设计规范、3 种设计模式指南、场景化提示词模板 |
| 文档层 | [docs/modules/](docs/README.md) | 仓库中实际存在的 8 个模块的功能文档：API、数据模型、代码模式、踩坑点 |

```text
使用 Skill 文档，帮我在 system 模块添加一个"通知公告"功能。
参考 docs/modules/system/code-patterns.md
```

- 入口：[使用指南总览](skills/usage/index.md) · [模块文档索引](docs/README.md)
- 文档只覆盖仓库中实际存在的模块；新增模块或调整模块后，同步更新 `CLAUDE.md` 与 `docs/README.md` 的模块列表。

## 仓库导航

| 路径 | 内容 |
| --- | --- |
| [CLAUDE.md](CLAUDE.md) | AI 辅助开发规范总索引 |
| [skills/](skills/) | 设计规范、设计模式、场景提示词模板 |
| [docs/modules/](docs/README.md) | 各模块功能文档 |
| [script/sql/](script/sql/) | 全量 SQL 脚本 |
| [script/docker-compose/](script/docker-compose/) | docker-compose 与使用说明 |
| [script/shell/](script/shell/) | deploy.sh 部署脚本 |
| [.github/workflows/maven.yml](.github/workflows/maven.yml) | CI 配置（push master 触发） |

## 致谢

本工程脚手架源自 [ruoyi-vue-pro](https://github.com/YunaiV/ruoyi-vue-pro)（芋道源码），在其基础上按帆业务诉求裁剪与改造。
