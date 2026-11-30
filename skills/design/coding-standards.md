# 编码规范 Skill

> 面向**新增代码**的强制约定。既有代码中的 Hutool、`BeanUtils` 用法保持不变，不因本规范批量重构。

## 元信息

- **ID**：`coding-standards`
- **名称**：编码规范
- **版本**：`1.1.0`
- **分类**：`design`
- **描述**：阿里巴巴开发规约基线、领域对象、分层与跨模块调用、工具库、对象转换、数据安全、变更边界、测试验证
- **创建日期**：`2026-11-30`
- **更新日期**：`2026-11-30`

## 一、适用范围

| 场景 | 要求 |
|------|------|
| 新增模块、新增实体、扩展功能 | 必须遵循 |
| 改造既有代码 | 改动的部分遵循；未改动的 Hutool / `BeanUtils` 用法保持原样 |
| 阅读既有代码 | 以代码实际写法为准，不能据本规范判定既有代码有误 |

## 二、阿里巴巴 Java 开发规约

- 基线：《阿里巴巴 Java 开发手册》（嵩山版），新增代码按手册自检。
- 仓库未配置 checkstyle / pmd 强制检查，属书面约定。
- 与项目既有约定冲突时，以项目约定为准（本文件其余条款、`crud-designer.md` 命名规范）。

### 通用检查点

| 维度 | 要求 |
|------|------|
| 命名 | 类 `UpperCamelCase`、方法与变量 `lowerCamelCase`、常量 `UPPER_SNAKE_CASE`、包名全小写 |
| 魔法值 | 状态、类型等取值使用枚举或常量，不直接写字面量 |
| 异常 | 不吞异常、不用异常控制流程、`finally` 中不 `return` |
| 集合 | `foreach` 中不增删元素；`HashMap` 初始化指定容量 |
| 日志 | `@Slf4j` + 占位符 `{}`，不拼接字符串 |

### 项目落地约定

| 项 | 约定 |
|------|------|
| Lombok | 遵循根目录 `lombok.config`：`accessors.chain=true`、`toString` / `equalsAndHashCode` 的 `callSuper=CALL`、`config.stopBubbling=true`；继承类加 `@EqualsAndHashCode(callSuper = true)` |
| 日志 | 类上 `@Slf4j`；占位符 `{}`，不拼接字符串；不打印凭据、完整请求体 |
| 参数校验 | `jakarta.validation` 注解；Controller / Service 类级 `@Validated`，请求体 `@Valid` |
| 权限 | `@PreAuthorize("@ss.hasPermission('<模块>:<域>:<操作>')")`；导出接口用 `export` 权限 |
| 接口文档 | `@Tag` / `@Operation` / `@Parameter` / `@Schema`（springdoc + Scalar，入口 `/scalar`） |
| 注释 | 类与公共方法写 JavaDoc；注释、文档使用中文；新增文件 `@author` 沿用所在模块现有风格 |

## 三、领域对象规范

按实际业务边界选择对象类型，**不追求 DO、DTO、VO、Query、BO、AO 类型齐全**。

| 类型 | 命名 | 位置 | 职责与边界 |
|------|------|------|-----------|
| DO | `XxxDO` | `dal/dataobject/{域}` | 持久化对象，与表结构对应；继承 `BaseDO`，含租户的表继承 `TenantBaseDO`；不作为 Controller 入参或出参，不跨模块暴露 |
| DTO | `XxxRespDTO`、`XxxCreateReqDTO` | `api/{域}/dto` | 跨模块传输；只包含该边界需要的数据，不暴露数据库细节 |
| VO | `XxxSaveReqVO`、`XxxPageReqVO`、`XxxListReqVO`、`XxxRespVO`、`XxxSimpleRespVO` | `controller/{端}/{域}/vo` | 接口请求、响应与展示；不承载业务逻辑，不直接返回 DO；新增与修改合并为 `SaveReqVO`，分页请求 `extends PageParam`，下拉用 `SimpleRespVO` |
| Query | `XxxQuery` | 按需（Service / Mapper 就近） | 封装模块内部多个或语义明确的查询条件，不以 `Map` 代替；与 `PageReqVO` / `ListReqVO` 并存，**禁止把现有查询请求 VO 批量改名为 Query** |
| BO | `XxxBO` | 按需（`service/{域}/bo`） | 仅在存在独立业务含义或行为时引入，不把普通数据载体命名为 BO；mall/trade、statistics、ai1 模块有使用 |
| AO | — | — | 不强制引入，当前仓库未使用 |

- 对象转换统一通过 `XxxConvert`（见「六、对象转换」）。
- 接口统一返回 `CommonResult<T>`（静态导入 `success(...)`）；分页统一 `PageParam` / `PageResult`。
- 业务异常：错误码定义在模块 `enums/ErrorCodeConstants.java`（分段编号），经 `ServiceExceptionUtils.exception(ERROR_CODE)` 抛出。
- 缓存：`@Cacheable` / `@CacheEvict` + `dal/redis/RedisKeyConstants`。

## 四、分层、目录与跨模块调用

模块标准目录（以 `cn.sailstack.module.{模块}` 为根）：

```text
api/            跨模块门面：XxxApi + XxxApiImpl + dto/XxxRespDTO
controller/
  admin/{域}/   管理端控制器 + vo/
  app/{域}/     用户端控制器（类名加 App 前缀）
service/{域}/   XxxService + XxxServiceImpl（@Service @Validated @Slf4j）
convert/{域}/   XxxConvert（MapStruct，INSTANCE 静态访问）
dal/
  dataobject/   XxxDO
  mysql/        XxxMapper extends BaseMapperX<XxxDO>
  redis/        RedisKeyConstants
enums/          含 ErrorCodeConstants.java
framework/      模块内 Spring 配置
job/、mq/、util/  定时任务、消息、工具（按需）
```

- 标准调用链：`Controller → Service → Mapper → DO`，Controller 不直接访问 Mapper。
- **Manager 层条件引入**：仅当业务模块存在**跨多个 Service 的业务流程公共协同**时，才引入 `XxxManager`。
- 职责划分：Manager 负责业务协调，Service 负责业务领域操作，Mapper（DAO）负责数据访问；依赖方向 `Controller → Manager → Service → Mapper`。
- 简单 CRUD 不得强行加层；当前 system / infra 业务模块没有 Manager 层（`SchedulerManager`、`WebSocketSessionManager` 等属框架基础组件命名，不是本层）。
- **跨模块调用必须走被调方 `api` 包**（`XxxApi` 接口 + `XxxApiImpl` 实现 + `dto/XxxRespDTO`），禁止直接注入其他模块的 Service / Mapper。
- **URL 前缀由包路径自动映射**（`WebProperties`）：`controller.admin.**` → `/admin-api`，`controller.app.**` → `/app-api`；Controller 的 `@RequestMapping` 不手写前缀。
- **事务、并发、幂等、重试、缓存、MQ、外部调用**：改动时必须检查重复执行、超时、部分失败与补偿路径。

## 五、工具库

- 新增代码的**第三方工具库只用 Guava（`com.google.common.*`）与 Commons Lang3（`org.apache.commons.lang3.*`）**。
- 不新增 Hutool 依赖与 `cn.hutool.*` 引用；既有 ai1、im 等模块的 Hutool 用法保持不变。
- 项目自带的 `cn.sailstack.framework.common.util.*`（`BeanUtils`、`CollectionUtils`、`MapUtils`、`DateUtils` 等）正常使用。其中 `BeanUtils` 基于 Spring `BeanUtils` 实现，不是 Hutool。
- 第三方 SDK 自带的工具类不受本约束。

## 六、对象转换（MapStruct）

- 新增代码统一使用 `convert/{域}/XxxConvert`：`@Mapper` 接口 + `INSTANCE = Mappers.getMapper(XxxConvert.class)`。
- 常用方法：

| 场景 | 方法 |
|------|------|
| `SaveReqVO` → DO | `XxxDO convert(XxxSaveReqVO bean)` |
| DO → `RespVO` | `XxxRespVO convert(XxxDO bean)` |
| DO → `RespDTO` | `XxxRespDTO convert(XxxDO bean)` |
| `CreateReqDTO` → `SaveReqVO` | `XxxSaveReqVO convert(XxxCreateReqDTO bean)`（跨模块调用时按需） |
| 列表 | `List<XxxRespVO> convertList(List<XxxDO> list)` |
| 分页 | `PageResult<XxxRespVO> convertPage(PageResult<XxxDO> page)` |
| Excel | `List<XxxExcelVO> convertExcelList(List<XxxDO> list)`（启用导出时） |

- 调用方分工：Service 负责 `ReqVO → DO`；Controller 与 `XxxApiImpl` 负责 `DO → RespVO / RespDTO`。
- 调用方（Service / Controller / Api）**不得直接使用 `BeanUtils`**，统一通过 `XxxConvert.INSTANCE`。
- `Convert` 内部允许复用 `BeanUtils.toBean` 做同名字段拷贝；多表拼装、字典翻译等复杂映射用 `default` 方法实现（现有 `UserConvert` 即此写法）。
- 既有代码中直接调用 `BeanUtils.toBean` 的地方保持不变。
- 依赖：`mapstruct` 由 `yudao-common` 传递引入，注解处理器已在根 `pom.xml` 配置，模块 pom 无需新增依赖。

## 七、数据与配置安全

- **SQL 一律参数绑定**：`#{}` 或 MyBatis-Plus Wrapper 条件；`${}` 仅可用于经白名单校验的标识符，禁止承接任何外部输入。
- **不读取、展示、复制或上传真实凭据**（密码、Token、私钥、证书、生产数据）；生产凭据通过环境变量注入（`application-prod.yaml` 已如此），代码、文档、测试快照只允许占位符。
- 本地调试使用脱敏或占位配置；真实凭据不落盘、不进入命令行参数或临时文件。
- 日志与异常输出不泄露凭据、完整请求体、敏感业务数据；仓库含 `operate-log` 审计日志，尤须注意最小披露。
- 发现疑似泄露，只报告文件路径或变量名，不回显内容。

## 八、变更边界

- 不擅自改变任务未授权的业务语义、默认值、状态流转、权限规则、异常码、接口字段或数据保留行为。
- 编写 DDL / 迁移脚本 ≠ 获准执行：未经明确授权不连接或修改共享、测试、生产数据库，不执行 `DROP`、`TRUNCATE`、批量删除、不可逆数据转换。
- 数据库变更须提供可审查、可回滚的迁移脚本，禁止清库或重建整套数据库；变更说明须含影响范围、前置条件、执行顺序、验证方法、回滚限制，无法安全回滚时明确指出。
- 修改 `yudao-framework` 等公共模块，或修改跨模块 `XxxApi`、`XxxRespDTO`、枚举、缓存键（`RedisKeyConstants`）、配置项名时，先查生产者 / 消费者 / 调用方，评估兼容性。
- 根 `pom.xml` 中被注释停用的模块（bpm、report 等）不要随意重新启用。

## 九、测试与验证

- JUnit 5；基类位于 `yudao-spring-boot-starter-test`：

| 基类 | 用途 |
|------|------|
| `BaseDbUnitTest` | H2 内存库 |
| `BaseDbAndRedisUnitTest` | H2 + Redis |
| `BaseRedisUnitTest` | jedis-mock |
| `BaseMockitoUnitTest` | 纯 Mockito |

- 写法：`@Import(XxxServiceImpl.class)` 导入被测 Service，`@MockitoBean` 打桩依赖，`RandomUtils.randomPojo` 造数；`BaseDbUnitTest` 已带 `@Sql("/sql/clean.sql")` 清理。
- 代码生成器配置 `unit-test-enable: false`，生成的 CRUD 默认无测试；改动核心 Service 时应补测试。
- 验证结果按三态诚实报告：**已运行且通过 / 已运行但失败 / 未运行**；未运行的检查不得描述为通过。
- 不删除测试、不放宽断言、不吞异常来换取绿色结果。
- CI 构建命令带 `-Dmaven.test.skip=true`，「构建通过」≠「测试通过」，不得混同表述。

## 十、检查清单

编码：

- [ ] 新增代码无 `cn.hutool` 引用，工具类来自 JDK、`framework.common.util`、Guava 或 Commons Lang3
- [ ] 无魔法值，状态 / 类型使用枚举或常量
- [ ] 参数校验注解与类级 `@Validated` 齐全
- [ ] 权限标识符合 `<模块>:<域>:<操作>`

分层与对象：

- [ ] 新增代码的对象转换通过 `XxxConvert.INSTANCE`，调用方未直接使用 `BeanUtils`
- [ ] Controller 未返回 DO，跨模块只通过 `api` 包的 DTO
- [ ] 仅跨多个 Service 的业务编排才引入 Manager
- [ ] 修改公共模块或跨模块契约前已核对调用方

安全与变更：

- [ ] SQL 无 `${}` 承接外部输入
- [ ] 代码 / 文档 / 日志中无真实凭据
- [ ] 迁移脚本可回滚，未包含 `DROP` / `TRUNCATE`
- [ ] 既有 Hutool / `BeanUtils` 用法未被批量改写

验证：

- [ ] 单元测试已编写或更新
- [ ] 验证结果按「已运行通过 / 已运行失败 / 未运行」三态报告

## 十一、与其它规范的关系

| 内容 | 出处 |
|------|------|
| 命名规范、错误码、权限标识 | [crud-designer.md](crud-designer.md) |
| DO 继承体系与注解 | [entity-designer.md](entity-designer.md) |
| Controller 注解与端点定义 | [api-designer.md](api-designer.md) |
| 建表 SQL 与字段命名 | [db-designer.md](db-designer.md) |
| 构建与运行命令 | 仓库根目录 `README.md` |
