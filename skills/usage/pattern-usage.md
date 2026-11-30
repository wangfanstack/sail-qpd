---
# Skills 自动引用配置
# AI 读取本文档时会自动加载以下规范文件，确保生成的代码符合项目规范
references:
  design:
    - path: skills/design/coding-standards.md
      reason: "编码规范 - 新增实现遵循工具库、领域对象与对象转换约定"
  patterns:
    - path: skills/design/patterns/factory-pattern.md
      reason: "工厂模式 - 对象创建的统一管理"
    - path: skills/design/patterns/strategy-pattern.md
      reason: "策略模式 - 算法族的统一接口"
    - path: skills/design/patterns/template-method-pattern.md
      reason: "模板方法模式 - 算法骨架的固定结构"
  reference_modules:
    - path: docs/modules/system/code-patterns.md
      reason: "系统模块 - 短信渠道的工厂+策略+模板方法组合案例"
    - path: docs/modules/infra/code-patterns.md
      reason: "基础设施模块 - 文件存储的工厂+策略+模板方法组合案例"
    - path: docs/modules/ai/code-patterns.md
      reason: "AI 模块 - 工厂+策略模式案例"
  usage_hint: "设计模式通常组合使用，参考 system 模块短信渠道、infra 模块文件存储的完整案例"
---

# 设计模式应用场景提示词指南

> 本文档提供设计模式应用的标准化提示词模板，帮助开发者快速选择和应用合适的设计模式。

---

## 目录

1. [设计模式选择指南](#1-设计模式选择指南)
2. [工厂模式应用提示词](#2-工厂模式应用提示词)
3. [策略模式应用提示词](#3-策略模式应用提示词)
4. [模板方法模式应用提示词](#4-模板方法模式应用提示词)
5. [实际案例分析](#5-实际案例分析)
6. [模式组合使用](#6-模式组合使用)

---

## 1. 设计模式选择指南

### 1.1 场景-模式映射表

| 场景描述 | 推荐模式 | 项目案例 |
|---------|---------|---------|
| 需要根据配置动态创建不同类型的客户端 | 工厂模式 + 策略模式 | 短信渠道（system）、文件存储（infra）、支付渠道（pay） |
| 需要统一处理流程，但具体实现不同 | 模板方法模式 | 客户端的初始化与配置刷新（system / infra）、支付下单流程（pay） |
| 需要动态切换算法或行为 | 策略模式 | AI 模型切换、数据权限规则 |
| 需要隔离第三方 SDK 差异 | 策略模式 + 工厂模式 | 短信平台 SDK、文件存储 SDK、AI 模型 SDK |
| 需要支持扩展新的产品类型 | 工厂模式 | 新增短信渠道、新增存储类型 |
| 需要管理多个同类对象实例 | 工厂模式（带缓存） | SmsClientFactoryImpl、FileClientFactoryImpl 缓存客户端 |

### 1.2 选择决策树

```
需要解决的问题是什么？
|
+-- 创建对象
|   |
|   +-- 创建逻辑复杂，需要封装 --> 工厂模式
|   +-- 需要根据类型动态创建 --> 工厂模式
|   +-- 需要缓存和复用实例 --> 工厂模式（带缓存）
|
+-- 行为变化
|   |
|   +-- 需要动态切换算法 --> 策略模式
|   +-- 有多种可互换的实现 --> 策略模式
|   +-- 需要统一流程框架 --> 模板方法模式
|
+-- 组合场景
    |
    +-- 创建 + 行为变化 --> 工厂模式 + 策略模式
    +-- 统一流程 + 具体实现不同 --> 工厂模式 + 模板方法模式
    +-- 完整的多渠道系统 --> 工厂 + 策略 + 模板方法
```

### 1.3 模式特性对比

| 特性 | 工厂模式 | 策略模式 | 模板方法模式 |
|-----|---------|---------|-------------|
| 类型 | 创建型 | 行为型 | 行为型 |
| 主要目的 | 封装对象创建 | 封装可互换算法 | 定义算法骨架 |
| 开闭原则 | 支持 | 支持 | 支持 |
| 扩展方式 | 新增工厂方法 | 新增策略类 | 新增子类 |
| 客户端感知 | 不感知具体类 | 需选择策略 | 不感知实现细节 |
| 适用场景 | 多类型创建 | 算法切换 | 流程标准化 |

---

## 2. 工厂模式应用提示词

### 2.1 标准提示词模板

```markdown
## 任务：使用工厂模式设计 [系统名称]

### 业务背景
[描述业务场景，例如：需要支持多种短信渠道，包括阿里云、腾讯云、华为云等]

### 设计要求

1. 创建抽象产品接口
   - 定义 [产品名称] 接口
   - 包含以下核心方法：
     - [方法1]：[功能描述]
     - [方法2]：[功能描述]

2. 创建具体产品实现
   - 为每种类型创建实现类
   - 实现类命名规范：[类型][产品]（如 AliyunSmsClient）

3. 创建工厂类
   - 工厂命名：[产品]Factory（如 SmsClientFactory）
   - 提供创建方法：createOrUpdate[产品](配置参数)
   - 考虑是否需要缓存实例

4. 注册机制
   - 在类型枚举中登记新类型
   - 在工厂中添加类型到实现类的映射
   - 支持动态注册新类型

### 参考实现
参考项目中 SmsClientFactoryImpl（system 模块）、FileClientFactoryImpl（infra 模块）的实现模式。
```

### 2.2 工厂模式提示词示例：多渠道短信系统

```markdown
## 任务：使用工厂模式设计短信客户端工厂

### 业务背景
系统需要支持多种短信渠道：阿里云、腾讯云、华为云、七牛云。
不同渠道有不同的 SDK 和签名方式，但对外需要提供统一的发送接口。

### 设计要求

#### Step 1: 创建短信客户端接口

```java
public interface SmsClient {

    Long getId();

    SmsSendRespDTO sendSms(Long logId, String mobile, String apiTemplateId,
                           List<KeyValue<String, Object>> templateParams) throws Throwable;

    List<SmsReceiveRespDTO> parseSmsReceiveStatus(String text) throws Throwable;

    SmsTemplateRespDTO getSmsTemplate(String apiTemplateId) throws Throwable;

}
```

#### Step 2: 创建抽象基类（结合模板方法）

```java
public abstract class AbstractSmsClient implements SmsClient {

    protected volatile SmsChannelProperties properties;

    public AbstractSmsClient(SmsChannelProperties properties) {
        this.properties = properties;
    }

    public final void init() {
        log.debug("[init][配置({}) 初始化完成]", properties);
    }

    public final void refresh(SmsChannelProperties properties) {
        // 判断是否更新
        if (properties.equals(this.properties)) {
            return;
        }
        log.info("[refresh][配置({})发生变化，重新初始化]", properties);
        this.properties = properties;
        // 初始化
        this.init();
    }

    @Override
    public Long getId() {
        return properties.getId();
    }

}
```

#### Step 3: 创建具体实现

```java
// 七牛云短信客户端
public class QiniuSmsClient extends AbstractSmsClient {

    public QiniuSmsClient(SmsChannelProperties properties) {
        super(properties);
        Assert.notEmpty(properties.getApiKey(), "apiKey 不能为空");
        Assert.notEmpty(properties.getApiSecret(), "apiSecret 不能为空");
    }

    @Override
    public SmsSendRespDTO sendSms(Long sendLogId, String mobile, String apiTemplateId,
                                  List<KeyValue<String, Object>> templateParams) throws Throwable {
        // 1. 组装请求并调用七牛云 API
        // 2. 解析响应，返回发送结果
        return null;
    }

    // parseSmsReceiveStatus / getSmsTemplate 实现略
}
```

#### Step 4: 创建工厂类

```java
public class SmsClientFactoryImpl implements SmsClientFactory {

    // 按渠道编号缓存
    private final ConcurrentMap<Long, AbstractSmsClient> channelIdClients = new ConcurrentHashMap<>();
    // 按渠道编码缓存
    private final ConcurrentMap<String, AbstractSmsClient> channelCodeClients = new ConcurrentHashMap<>();

    @Override
    public SmsClient getSmsClient(Long channelId) {
        return channelIdClients.get(channelId);
    }

    @Override
    public SmsClient getSmsClient(String channelCode) {
        return channelCodeClients.get(channelCode);
    }

    @Override
    public SmsClient createOrUpdateSmsClient(SmsChannelProperties properties) {
        AbstractSmsClient client = channelIdClients.get(properties.getId());
        if (client == null) {
            client = this.createSmsClient(properties);
            client.init();
            channelIdClients.put(client.getId(), client);
        } else {
            client.refresh(properties);
        }
        return client;
    }

    private AbstractSmsClient createSmsClient(SmsChannelProperties properties) {
        SmsChannelEnum channelEnum = SmsChannelEnum.getByCode(properties.getCode());
        Assert.notNull(channelEnum, String.format("渠道类型(%s) 为空", channelEnum));
        switch (channelEnum) {
            case ALIYUN: return new AliyunSmsClient(properties);
            case TENCENT: return new TencentSmsClient(properties);
            case HUAWEI: return new HuaweiSmsClient(properties);
            case QINIU: return new QiniuSmsClient(properties);
        }
        log.error("[createSmsClient][配置({}) 找不到合适的客户端实现]", properties);
        throw new IllegalArgumentException(String.format("配置(%s) 找不到合适的客户端实现", properties));
    }

}
```

### 预期产出
1. SmsClient 接口定义
2. AbstractSmsClient 抽象类
3. 各云厂商的具体实现类（Aliyun / Tencent / Huawei / Qiniu）
4. SmsChannelEnum 渠道枚举
5. SmsClientFactoryImpl 工厂类
```

### 2.3 扩展指南提示词

```markdown
## 任务：在现有工厂中新增产品类型

### 背景
需要在 [现有系统] 中新增支持 [新类型]。

### 扩展步骤

1. **创建配置类**
   - 实现 [Config接口]
   - 定义新类型特有的配置字段

2. **创建实现类**
   - 继承 [抽象基类]
   - 实现所有抽象方法

3. **注册到工厂**
   - 在枚举中添加新类型
   - 在工厂映射中添加对应关系

4. **添加测试**
   - 编写单元测试验证功能

### 遵循原则
- 开闭原则：扩展开放，修改关闭
- 新增类型不应修改已有实现类
- 只需在工厂中添加映射关系
```

---

## 3. 策略模式应用提示词

### 3.1 标准提示词模板

```markdown
## 任务：使用策略模式设计 [功能名称]

### 业务背景
[描述需要支持多种算法/行为的场景]

### 设计要求

1. 定义策略接口
   - 命名：[行为名称]Strategy 或直接作为核心接口
   - 包含所有策略共有的方法

2. 实现具体策略
   - 每种算法/行为一个实现类
   - 实现类命名：[类型][行为名称]Strategy

3. 上下文使用
   - 通过接口引用调用策略
   - 可在运行时切换策略

4. 策略选择
   - 结合工厂模式创建策略实例
   - 根据配置/参数选择策略

### 参考实现
参考项目中 SmsClient（system 模块）、FileClient（infra 模块）接口的多实现。
```

### 3.2 策略模式提示词示例：多AI模型适配

```markdown
## 任务：使用策略模式设计AI模型适配层

### 业务背景
系统需要支持多种AI模型：OpenAI、Claude、百度文心一言、智谱AI、阿里通义千问等。
不同模型的API调用方式、参数格式不同，但对外需要提供统一的聊天、图像生成接口。

### 设计要求

#### Step 1: 定义AI模型策略接口

```java
// Spring AI 已经提供了统一接口，我们基于此进行适配
public interface AiModelFactory {

    // 获取聊天模型
    ChatModel getOrCreateChatModel(AiModelDO model);

    // 获取图像模型
    ImageModel getOrCreateImageModel(AiModelDO model);

    // 获取向量模型
    EmbeddingModel getOrCreateEmbeddingModel(AiModelDO model);
}
```

#### Step 2: 实现具体策略（各平台适配）

```java
@Service
public class AiModelFactoryImpl implements AiModelFactory {

    // 使用缓存避免重复创建
    private static final SingletonCache<ChatModel> CHAT_MODEL_CACHE = new SingletonCache<>();

    @Override
    public ChatModel getOrCreateChatModel(AiModelDO model) {
        String cacheKey = buildCacheKey(model);
        return CHAT_MODEL_CACHE.get(cacheKey, () -> doCreateChatModel(model));
    }

    private ChatModel doCreateChatModel(AiModelDO model) {
        AiPlatformEnum platform = AiPlatformEnum.valueOf(model.getPlatform());
        String apiKey = getApiKey(model.getKeyId());
        String url = model.getUrl();

        // 策略选择：根据平台类型创建不同的模型实例
        return switch (platform) {
            case OPENAI -> buildOpenAIChatModel(apiKey, url);
            case ANTHROPIC -> buildAnthropicChatModel(apiKey, url);
            case YI_YAN -> buildYiYanChatModel(apiKey, url);
            case ZHI_PU -> buildZhiPuChatModel(apiKey, url);
            case TONG_YI -> buildTongYiChatModel(apiKey, url);
            case DEEP_SEEK -> buildDeepSeekChatModel(apiKey, url);
            case OLLAMA -> buildOllamaChatModel(url);
            default -> throw new IllegalArgumentException("Unknown platform: " + platform);
        };
    }

    // 各平台具体创建方法
    private ChatModel buildOpenAIChatModel(String apiKey, String url) {
        OpenAiApi api = OpenAiApi.builder()
            .apiKey(apiKey)
            .baseUrl(url)
            .build();
        return OpenAIChatModel.builder()
            .openAiApi(api)
            .toolCallingManager(getToolCallingManager())
            .build();
    }

    private ChatModel buildZhiPuChatModel(String apiKey, String url) {
        ZhiPuApi api = new ZhiPuApi(apiKey);
        return new ZhiPuChatModel(api);
    }

    // 其他平台实现...
}
```

#### Step 3: 定义平台枚举

```java
@Getter
@AllArgsConstructor
public enum AiPlatformEnum {

    // 国际平台
    OPENAI("OpenAI", "OpenAI"),
    ANTHROPIC("Anthropic", "Anthropic Claude"),
    GEMINI("Gemini", "Google Gemini"),

    // 国内平台
    YI_YAN("YiYan", "百度文心一言"),
    ZHI_PU("ZhiPu", "智谱AI"),
    TONG_YI("TongYi", "阿里通义千问"),
    DEEP_SEEK("DeepSeek", "DeepSeek"),
    MINI_MAX("MiniMax", "MiniMax"),

    // 本地部署
    OLLAMA("Ollama", "Ollama 本地模型");

    private final String platform;
    private final String name;
}
```

#### Step 4: 服务层使用策略

```java
@Service
public class AiChatMessageServiceImpl implements AiChatMessageService {

    @Resource
    private AiModelFactory aiModelFactory;
    @Resource
    private AiModelService modelService;

    @Override
    public Flux<CommonResult<AiChatMessageSendRespVO>> sendChatMessageStream(
            AiChatMessageSendReqVO sendReqVO, Long userId) {

        // 1. 获取模型配置
        AiModelDO model = modelService.getRequiredAiModel(sendReqVO.getModelId());

        // 2. 通过工厂获取对应的策略实例（ChatModel）
        ChatModel chatModel = aiModelFactory.getOrCreateChatModel(model);

        // 3. 构建消息上下文
        List<Message> messages = buildMessages(sendReqVO);

        // 4. 调用策略（统一接口，内部实现不同）
        return chatModel.stream(new Prompt(messages))
            .map(response -> buildResponse(response));
    }
}
```

### 设计优势
1. 统一接口：所有AI平台通过ChatModel统一调用
2. 易于扩展：新增平台只需添加枚举和创建方法
3. 缓存优化：使用Singleton缓存避免重复创建连接
4. 配置驱动：通过数据库配置切换模型

### 预期产出
1. AiPlatformEnum 枚举定义
2. AiModelFactory 接口
3. AiModelFactoryImpl 实现类
4. 各平台ChatModel构建方法
```

### 3.3 策略模式扩展提示词

```markdown
## 任务：在策略模式中新增策略

### 背景
需要在现有 [策略系统] 中新增 [新策略类型]。

### 扩展步骤

1. **确认策略接口方法**
   - 查看现有接口定义
   - 确定需要实现的方法列表

2. **创建具体策略类**
   - 实现策略接口
   - 处理特定于新策略的逻辑

3. **更新工厂/上下文**
   - 在枚举中添加新类型
   - 在工厂中添加创建分支

4. **测试验证**
   - 编写单元测试
   - 验证与现有策略的兼容性

### 注意事项
- 保持接口一致性
- 处理策略特有的异常
- 考虑配置参数的差异
```

---

## 4. 模板方法模式应用提示词

### 4.1 标准提示词模板

```markdown
## 任务：使用模板方法模式设计 [流程名称]

### 业务背景
[描述需要统一流程但实现细节不同的场景]

### 设计要求

1. 创建抽象类
   - 定义模板方法（final修饰）
   - 定义抽象方法（由子类实现）
   - 可定义钩子方法（可选实现）

2. 模板方法流程
   - 步骤1：参数校验
   - 步骤2：调用子类实现
   - 步骤3：结果处理
   - 步骤4：异常处理

3. 具体实现类
   - 继承抽象类
   - 实现所有抽象方法

### 参考实现
参考项目中 AbstractFileClient（infra 模块）、AbstractSmsClient（system 模块）的实现模式。
```

### 4.2 模板方法模式提示词示例：文件客户端抽象

```markdown
## 任务：使用模板方法模式设计文件客户端基类

### 业务背景
系统支持多种文件存储方式（本地、数据库、FTP、SFTP、S3），每种客户端的初始化与配置刷新流程相似：
配置变更比对 → 重新初始化
但具体的初始化细节不同。

### 设计要求

#### Step 1: 创建抽象基类

```java
public abstract class AbstractFileClient<Config extends FileClientConfig> implements FileClient {

    private final Long id;
    protected Config config;
    private Config originalConfig;

    public AbstractFileClient(Long id, Config config) {
        this.id = id;
        this.config = config;
        this.originalConfig = config;
    }

    // ==================== 模板方法 ====================

    /**
     * 初始化 - 模板方法
     * 定义固定的执行流程，子类不能修改
     */
    public final void init() {
        doInit();
        log.debug("[init][配置({}) 初始化完成]", config);
    }

    /**
     * 配置刷新 - 模板方法
     */
    public final void refresh(Config config) {
        // 判断是否更新
        if (config.equals(this.originalConfig)) {
            return;
        }
        log.info("[refresh][配置({})发生变化，重新初始化]", config);
        this.config = config;
        this.originalConfig = config;
        // 初始化
        this.init();
    }

    // ==================== 抽象方法（子类必须实现） ====================

    /**
     * 自定义初始化 - 由子类实现具体的 SDK 初始化逻辑
     */
    protected abstract void doInit();

    @Override
    public Long getId() {
        return id;
    }

}
```

#### Step 2: 创建具体实现

```java
// 本地文件客户端
public class LocalFileClient extends AbstractFileClient<LocalFileClientConfig> {

    public LocalFileClient(Long id, LocalFileClientConfig config) {
        super(id, config);
    }

    @Override
    protected void doInit() {
        // 本地存储无需初始化 SDK
    }

    @Override
    public String upload(byte[] content, String path, String type) {
        // 1. 写入文件
        // 2. 拼接并返回访问地址
        return super.formatFileUrl(config.getDomain(), path);
    }

    @Override
    public void delete(String path) {
        // 删除文件
    }

    @Override
    public byte[] getContent(String path) {
        // 读取文件
        return null;
    }

}

// S3 文件客户端
public class S3FileClient extends AbstractFileClient<S3FileClientConfig> {

    private S3Client client;

    @Override
    protected void doInit() {
        // 补全 domain，并基于 endpoint / accessKey / accessSecret 初始化 S3Client
    }

    @Override
    public String upload(byte[] content, String path, String type) {
        // 构造 PutObjectRequest 并上传
        return null;
    }

    // delete / getContent / presignXxx 实现略
}
```

### 模板方法优势

1. **流程标准化**：所有存储客户端遵循统一的初始化与刷新流程
2. **代码复用**：配置比对等公共逻辑在基类实现
3. **易于维护**：修改公共逻辑只需修改基类
4. **扩展性强**：新增存储类型只需继承基类实现抽象方法

### 预期产出
1. AbstractFileClient 抽象基类
2. 各存储具体实现类
3. 统一的配置热刷新机制
```

### 4.3 模板方法扩展提示词

```markdown
## 任务：在模板方法模式中新增实现

### 背景
需要在现有 [模板类] 的基础上新增 [新实现类型]。

### 扩展步骤

1. **创建配置类**
   - 实现 FileClientConfig，定义新存储类型特有的配置字段
   - 使用 jakarta validation 注解校验必填项

2. **创建具体实现类**
   - 继承 AbstractFileClient<新配置类>
   - 在 doInit() 中初始化第三方 SDK
   - 实现 upload / delete / getContent 等方法

3. **注册到工厂**
   - 在 FileStorageEnum 中添加枚举项，登记存储编号、配置类、客户端类
   - 工厂 FileClientFactoryImpl 按枚举反射创建，无需修改工厂代码

### 代码模板

```java
public class XxxFileClient extends AbstractFileClient<XxxFileClientConfig> {

    private XxxSdkClient client;

    public XxxFileClient(Long id, XxxFileClientConfig config) {
        super(id, config);
    }

    @Override
    protected void doInit() {
        // 初始化 SDK 客户端
        this.client = new XxxSdkClient(config.getEndpoint(), config.getAccessKey());
    }

    @Override
    public String upload(byte[] content, String path, String type) throws Exception {
        // 调用第三方 API 并返回访问地址
        XxxObject result = client.putObject(path, content, type);
        return config.getDomain() + "/" + path;
    }

    @Override
    public void delete(String path) throws Exception {
        client.deleteObject(path);
    }

    @Override
    public byte[] getContent(String path) throws Exception {
        return client.getObject(path);
    }

    // 其他可选能力（如预签名地址）按需覆写 default 方法
}
```
```

---

## 5. 实际案例分析

### 5.1 案例一：多渠道短信系统（system）

#### 业务场景
系统需要支持阿里云、腾讯云、华为云、七牛云等短信渠道，每种渠道有不同的：
- 签名与认证方式
- API 调用方式
- 回调与状态报告格式

#### 设计方案

**模式组合**：工厂模式 + 策略模式 + 模板方法模式

```
┌─────────────────────────────────────────────────────────────┐
│                  SmsClientFactoryImpl                         │
│              （工厂模式 - 创建并缓存客户端）                    │
│                                                              │
│  createOrUpdateSmsClient(properties)                         │
│    ──> 按 channelId 缓存：不存在则创建，已存在则 refresh       │
└──────────────────────┬──────────────────────────────────────┘
                       │ 创建
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                    AbstractSmsClient                          │
│        （模板方法模式 - 固定初始化与配置刷新流程）              │
└──────────────────────┬──────────────────────────────────────┘
                       │ 继承
         ┌─────────────┼─────────────┬─────────────┐
         ▼             ▼             ▼             ▼
┌──────────────┐ ┌───────────────┐ ┌──────────────┐ ┌──────────────┐
│AliyunSmsClient│ │TencentSmsClient│ │HuaweiSmsClient│ │QiniuSmsClient│
│  （阿里云）   │ │  （腾讯云）    │ │  （华为云）   │ │  （七牛云）   │
│ 策略模式实现  │ │ 策略模式实现   │ │ 策略模式实现  │ │ 策略模式实现  │
└──────────────┘ └───────────────┘ └──────────────┘ └──────────────┘
```

#### 关键代码

```java
// 策略接口（SmsClient）- 定义统一行为
public interface SmsClient {
    Long getId();
    SmsSendRespDTO sendSms(Long logId, String mobile, String apiTemplateId,
                           List<KeyValue<String, Object>> templateParams) throws Throwable;
    List<SmsReceiveRespDTO> parseSmsReceiveStatus(String text) throws Throwable;
}

// 模板方法（AbstractSmsClient）- 定义配置刷新骨架
public abstract class AbstractSmsClient implements SmsClient {
    public final void refresh(SmsChannelProperties properties) {
        if (properties.equals(this.properties)) return;
        this.properties = properties;
        this.init();
    }
}

// 工厂（SmsClientFactoryImpl）- 创建和管理客户端
public class SmsClientFactoryImpl implements SmsClientFactory {
    private final ConcurrentMap<Long, AbstractSmsClient> channelIdClients = new ConcurrentHashMap<>();

    @Override
    public SmsClient getSmsClient(Long channelId) {
        return channelIdClients.get(channelId);
    }
}
```

#### 扩展指南：新增短信渠道

```markdown
## 任务：新增短信渠道

### 步骤

1. **添加枚举**

```java
// SmsChannelEnum
XXD("XXD", "XXD 云");
```

2. **创建客户端类**

```java
public class XxdSmsClient extends AbstractSmsClient {

    public XxdSmsClient(SmsChannelProperties properties) {
        super(properties);
    }

    @Override
    public SmsSendRespDTO sendSms(Long logId, String mobile, String apiTemplateId,
                                  List<KeyValue<String, Object>> templateParams) throws Throwable {
        // 调用渠道 API 发送短信
        return null;
    }

    // parseSmsReceiveStatus / getSmsTemplate 实现略
}
```

3. **注册到工厂**

```java
// SmsClientFactoryImpl#createSmsClient 的 switch 中添加分支
case XXD: return new XxdSmsClient(properties);
```
```

---

### 5.2 案例二：多存储类型文件系统（infra）

#### 业务场景
系统需要支持多种文件存储方式：本地存储、数据库存储、S3（MinIO / OSS / COS 等）、FTP、SFTP。不同存储方式的：
- 配置参数不同
- 上传 / 下载 / 删除实现不同
- 访问 URL 生成方式不同

#### 设计方案

**模式组合**：策略模式 + 工厂模式 + 模板方法模式

```
┌─────────────────────────────────────────────────────────────┐
│                    FileClientFactoryImpl                      │
│              （工厂模式 - 创建并缓存客户端）                    │
└──────────────────────┬──────────────────────────────────────┘
                       │
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                   AbstractFileClient                          │
│              （模板方法模式 - 统一初始化与配置刷新）            │
└──────────────────────┬──────────────────────────────────────┘
                       │
          ┌────────────┼────────────┬────────────┬───────────┐
          ▼            ▼            ▼            ▼           ▼
┌──────────────┐ ┌─────────────┐ ┌─────────────┐ ┌──────────┐ ┌─────────────┐
│LocalFileClient│ │ DBFileClient│ │ FtpFileClient│ │SftpFileClient│ │ S3FileClient│
│   （本地）    │ │  （数据库）  │ │   （FTP）    │ │  （SFTP）  │ │（S3/OSS 等）│
└──────────────┘ └─────────────┘ └─────────────┘ └──────────┘ └─────────────┘
```

#### 关键代码

```java
// 策略接口
public interface FileClient {
    Long getId();
    String upload(byte[] content, String path, String type) throws Exception;
    void delete(String path) throws Exception;
    byte[] getContent(String path) throws Exception;
    // getContentStream / presignPutUrl / presignGetUrl / presignDownloadUrl 是 default 方法，
    // 预签名能力默认抛 UnsupportedOperationException，仅 S3FileClient 覆写
}

// 模板方法
public abstract class AbstractFileClient<Config extends FileClientConfig> implements FileClient {
    public final void init() {
        doInit();
    }
    protected abstract void doInit();
}

// 枚举定义类型与类映射
@Getter
@AllArgsConstructor
public enum FileStorageEnum {
    DB(1, DBFileClientConfig.class, DBFileClient.class),
    LOCAL(10, LocalFileClientConfig.class, LocalFileClient.class),
    FTP(11, FtpFileClientConfig.class, FtpFileClient.class),
    SFTP(12, SftpFileClientConfig.class, SftpFileClient.class),
    S3(20, S3FileClientConfig.class, S3FileClient.class);

    private final Integer storage;
    private final Class<? extends FileClientConfig> configClass;
    private final Class<? extends FileClient> clientClass;
}
// FileClientFactoryImpl 按枚举登记的 clientClass，反射调用 (Long id, Config config) 构造方法创建客户端并缓存
```

---

### 5.3 案例三：多AI模型适配

#### 业务场景
系统需要支持多种AI平台：OpenAI、Claude、文心一言、智谱AI、通义千问、DeepSeek、Ollama本地部署等。不同平台：
- API格式不同
- 认证方式不同
- 响应结构不同

#### 设计方案

**模式组合**：工厂模式 + 策略模式

```
┌─────────────────────────────────────────────────────────────┐
│                    AiModelFactory                            │
│                 （工厂模式 - 创建模型实例）                     │
│                                                              │
│  getOrCreateChatModel(model) -> 缓存获取或创建               │
└──────────────────────┬──────────────────────────────────────┘
                       │ switch by platform
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                      ChatModel                               │
│              (Spring AI 统一接口 - 策略模式)                  │
│                                                              │
│  call(Prompt) -> ChatResponse                               │
│  stream(Prompt) -> Flux<ChatResponse>                       │
└──────────────────────┬──────────────────────────────────────┘
                       │ 实现
     ┌─────────────────┼─────────────────┬─────────────────┐
     ▼                 ▼                 ▼                 ▼
┌─────────────┐ ┌─────────────┐ ┌─────────────┐ ┌─────────────┐
│OpenAIChat   │ │ZhiPuChat    │ │DeepSeekChat │ │OllamaChat   │
│   Model     │ │   Model     │ │   Model     │ │   Model     │
└─────────────┘ └─────────────┘ └─────────────┘ └─────────────┘
```

#### 关键代码

```java
// 工厂实现
@Service
public class AiModelFactoryImpl implements AiModelFactory {

    @Override
    public ChatModel getOrCreateChatModel(AiModelDO model) {
        String cacheKey = buildCacheKey(model);
        return Singleton.get(cacheKey, () -> doCreateChatModel(model));
    }

    private ChatModel doCreateChatModel(AiModelDO model) {
        AiPlatformEnum platform = AiPlatformEnum.valueOf(model.getPlatform());

        return switch (platform) {
            case OPENAI -> buildOpenAIChatModel(model);
            case ANTHROPIC -> buildAnthropicChatModel(model);
            case ZHI_PU -> buildZhiPuChatModel(model);
            case DEEP_SEEK -> buildDeepSeekChatModel(model);
            case OLLAMA -> buildOllamaChatModel(model);
            // ... 其他平台
        };
    }
}
```

---

## 6. 模式组合使用

### 6.1 三种模式的协作关系

```
┌────────────────────────────────────────────────────────────────┐
│                        业务场景                                 │
│              "需要支持多种XXX，统一调用方式"                     │
└────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌────────────────────────────────────────────────────────────────┐
│                      工厂模式                                   │
│                                                                 │
│  职责：创建具体实例                                              │
│  - 根据类型/配置创建对应的实现类实例                              │
│  - 缓存已创建的实例                                              │
│  - 支持配置热刷新                                                │
│                                                                 │
│  产出：Product 接口的实现类实例                                   │
└────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌────────────────────────────────────────────────────────────────┐
│                      策略模式                                   │
│                                                                 │
│  职责：定义统一行为接口                                          │
│  - 定义所有实现类共有的方法                                      │
│  - 不同实现类提供不同的算法/行为                                  │
│  - 运行时可切换                                                  │
│                                                                 │
│  产出：Product 接口定义                                          │
└────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌────────────────────────────────────────────────────────────────┐
│                    模板方法模式                                 │
│                                                                 │
│  职责：定义统一流程骨架                                          │
│  - 定义模板方法（final）控制执行流程                              │
│  - 定义抽象方法由子类实现                                        │
│  - 复用公共逻辑（校验、异常处理、日志）                           │
│                                                                 │
│  产出：AbstractProduct 抽象类                                    │
└────────────────────────────────────────────────────────────────┘
```

### 6.2 组合使用提示词模板

```markdown
## 任务：使用设计模式组合设计 [系统名称]

### 业务场景
[描述业务需求，强调多类型支持、统一调用、流程标准化]

### 设计要求

#### 1. 策略层设计（定义行为）

**创建策略接口**
```java
public interface [Product] {
    // 核心业务方法
    Result doSomething(Request request);
}
```

#### 2. 模板层设计（定义流程）

**创建抽象基类**
```java
public abstract class Abstract[Product] implements [Product] {
    // 模板方法
    @Override
    public final Result doSomething(Request request) {
        // 1. 参数校验
        validate(request);
        // 2. 执行业务
        try {
            return doDoSomething(request);
        } catch (Exception e) {
            // 3. 异常处理
            return handleException(e);
        }
    }

    // 抽象方法
    protected abstract Result doDoSomething(Request request);
    protected abstract void doInit();
}
```

#### 3. 工厂层设计（创建实例）

**创建工厂接口和实现**
```java
public interface [Product]Factory {
    [Product] get[Product](Long id);
    [Product] create[Product](Config config);
}

@Component
public class [Product]FactoryImpl implements [Product]Factory {
    private final ConcurrentMap<Long, [Product]> cache = new ConcurrentHashMap<>();

    @Override
    public [Product] get[Product](Long id) {
        return cache.computeIfAbsent(id, this::create[Product]);
    }
}
```

#### 4. 具体实现

**为每种类型创建实现类**
```java
public class [Type][Product] extends Abstract[Product] {
    @Override
    protected void doInit() {
        // 初始化特定类型
    }

    @Override
    protected Result doDoSomething(Request request) {
        // 实现特定逻辑
    }
}
```

### 预期产出
1. [Product] 接口定义
2. Abstract[Product] 抽象类
3. [Product]Factory 工厂类
4. 多个具体实现类
5. 类型枚举定义
```

### 6.3 扩展新类型的标准流程

```markdown
## 任务：在组合模式系统中扩展新类型

### 扩展流程图

```
┌─────────────────┐
│ 1. 创建配置类    │  实现 Config 接口，定义新类型配置字段
└────────┬────────┘
         │
         ▼
┌─────────────────┐
│ 2. 创建实现类    │  继承抽象基类，实现所有抽象方法
└────────┬────────┘
         │
         ▼
┌─────────────────┐
│ 3. 添加枚举值    │  在类型枚举中添加新类型定义
└────────┬────────┘
         │
         ▼
┌─────────────────┐
│ 4. 注册到工厂    │  在工厂的映射Map中添加类型-类关系
└────────┬────────┘
         │
         ▼
┌─────────────────┐
│ 5. 编写测试      │  验证新类型功能正确性
└─────────────────┘
```

### 扩展代码模板

```java
// Step 1: 配置类
@Data
public class [NewType]Config implements Config {
    private String field1;
    private String field2;
    // ...
}

// Step 2: 实现类
public class [NewType][Product] extends Abstract[Product]<[NewType]Config> {

    public [NewType][Product](Long id, [NewType]Config config) {
        super(id, config);
    }

    @Override
    protected void doInit() {
        // 初始化逻辑
    }

    @Override
    protected Result doDoSomething(Request request) {
        // 业务逻辑
    }
}

// Step 3: 枚举
[NEW_TYPE](100, "[NewType]", "新类型描述");

// Step 4: 工厂注册
CLIENT_MAP.put(TypeEnum.NEW_TYPE, [NewType][Product].class);

// Step 5: 测试
@Test
void test[NewType]() {
    // ...
}
```
```

---

## 附录：项目中的设计模式文件索引

### 工厂模式实现位置

| 模块 | 工厂类 | 路径 |
|-----|-------|------|
| system | SmsClientFactoryImpl | yudao-module-system/.../framework/sms/core/client/impl/SmsClientFactoryImpl.java |
| infra | FileClientFactoryImpl | yudao-module-infra/.../framework/file/core/client/FileClientFactoryImpl.java |
| ai | AiModelFactoryImpl | yudao-module-ai/.../framework/ai/core/model/AiModelFactoryImpl.java |
| pay | PayClientFactoryImpl | yudao-module-pay/.../framework/pay/core/client/impl/PayClientFactoryImpl.java |

### 策略模式实现位置

| 模块 | 策略接口 | 实现类 |
|-----|---------|--------|
| system | SmsClient | AliyunSmsClient, TencentSmsClient, HuaweiSmsClient, QiniuSmsClient |
| infra | FileClient | LocalFileClient, DBFileClient, FtpFileClient, SftpFileClient, S3FileClient |
| ai | ChatModel（Spring AI 提供） | 由 AiModelFactoryImpl 按平台创建的各平台 ChatModel |
| yudao-framework | DataPermissionRule | DeptDataPermissionRule |

### 模板方法模式实现位置

| 模块 | 抽象类 | 路径 |
|-----|-------|------|
| system | AbstractSmsClient | yudao-module-system/.../framework/sms/core/client/impl/AbstractSmsClient.java |
| infra | AbstractFileClient | yudao-module-infra/.../framework/file/core/client/AbstractFileClient.java |

---

> 文档版本：1.1.0
> 更新日期：2026-11-26
> 维护者：Technical Writer Agent
