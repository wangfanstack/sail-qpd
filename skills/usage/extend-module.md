---
# Skills 自动引用配置
# AI 读取本文档时会自动加载以下规范文件，确保生成的代码符合项目规范
references:
  design:
    - path: skills/design/api-designer.md
      reason: "API 接口设计规范 - 扩展接口需遵循现有规范"
    - path: skills/design/entity-designer.md
      reason: "实体类设计规范 - 新增实体需遵循 DO 规范"
    - path: skills/design/coding-standards.md
      reason: "编码规范 - 阿里规约、领域对象、Manager 层、工具库、MapStruct 对象转换"
  module_guide:
    prompt: "请指定要扩展的模块，AI 将加载对应模块的 skill 文档"
    mapping:
      system: docs/modules/system/code-patterns.md
      infra: docs/modules/infra/code-patterns.md
      pay: docs/modules/pay/code-patterns.md
      member: docs/modules/member/code-patterns.md
      mall: docs/modules/mall/code-patterns.md
      ai1: docs/modules/ai1/code-patterns.md
      im: docs/modules/im/code-patterns.md
  patterns:
    - path: skills/design/patterns/factory-pattern.md
      reason: "工厂模式 - 渠道/平台扩展时注册到工厂"
    - path: skills/design/patterns/strategy-pattern.md
      reason: "策略模式 - 新增策略实现"
  usage_hint: "使用时请在提示词中指定模块名，如：'目标模块：infra'"
---

# Skill 使用指南 - 扩展模块场景

本文档提供完整的提示词模板，用于指导 AI 扩展现有模块功能。基于项目中已引入模块的 Skill 文档提炼，覆盖最常见的扩展场景。

---

## 一、场景说明

### 何时使用扩展模块

扩展模块场景适用于以下情况：

| 场景类型 | 描述 | 典型示例 |
|---------|------|---------|
| **新增渠道/平台** | 为模块添加新的外部服务接入能力 | 新增短信渠道、新增 AI 平台、新增存储类型 |
| **新增策略实现** | 扩展现有策略模式的新策略 | 新增数据权限规则、新增消息推送渠道 |
| **新增业务实体** | 在模块内添加新的业务对象 | 新增通知类型、新增AI能力（语音合成） |
| **功能增强** | 扩展现有功能的能力范围 | 短信新增回执解析、文件存储新增预签名能力 |

### 扩展前判断标准

在使用本文档前，请确认：

1. **模块已存在** - 目标模块在 `yudao-module-*` 中已定义
2. **有对应 Skill 文档** - 在 `docs/modules/{module}/code-patterns.md` 中有知识文档
3. **扩展类型明确** - 明确是渠道扩展、策略扩展还是业务实体扩展
4. **遵循现有模式** - 参考现有实现，保持架构一致性

---

## 二、提示词模板

### 模板概述

以下模板遵循"角色-上下文-分析-输出"四段式结构，确保 AI 能够准确理解需求并生成符合项目规范的代码。

### 完整提示词模板

```markdown
## 角色

你是一位资深的 Java 架构师，精通 Spring Boot、MyBatis-Plus、设计模式，熟悉 yudao-vue-pro 项目架构。
你将帮助用户扩展现有模块的功能，确保新功能符合项目规范、代码风格一致。

## 上下文

### 项目信息
- 项目：yudao-vue-pro（芋道源码）
- 架构：分层架构（Controller -> Service -> DAL），模块化设计
- 技术栈：Spring Boot 3.x、MyBatis-Plus、OpenAPI 3（Swagger v3）等

### 目标模块
- 模块名称：{模块名称，如 system/infra/ai1/mall}
- 模块路径：yudao-module-{模块}
- Skill 文档：docs/modules/{模块}/code-patterns.md

### 扩展需求
- 扩展类型：{渠道扩展 | 策略扩展 | 业务实体扩展}
- 具体需求：{详细描述要扩展的功能}

### 参考实现
请参考模块中已有的类似实现：
- {参考实现1名称}：{参考实现路径}
- {参考实现2名称}：{参考实现路径}

## 分析步骤

请按以下步骤分析扩展需求：

### 步骤 1：分析扩展类型
确定本次扩展属于哪种类型：
- [ ] 渠道/平台扩展：需要创建新的 Client 实现类
- [ ] 策略扩展：需要实现策略接口
- [ ] 业务实体扩展：需要创建完整的 DO/Mapper/Service/Controller

### 步骤 2：识别需要创建/修改的文件
根据扩展类型，列出需要创建的文件清单：

**渠道/平台扩展**：
| 序号 | 文件类型 | 文件路径 | 说明 |
|-----|---------|---------|------|
| 1 | 枚举类 | enums/XxxEnum.java | 添加新渠道编码 |
| 2 | 配置类 | framework/.../XxxConfig.java | 定义配置字段 |
| 3 | 客户端类 | framework/.../XxxClient.java | 实现核心逻辑 |
| 4 | 工厂注册 | ...FactoryImpl.java | 注册到工厂 |
| 5 | 单元测试 | test/.../XxxClientTest.java | 验证功能 |

**策略扩展**：
| 序号 | 文件类型 | 文件路径 | 说明 |
|-----|---------|---------|------|
| 1 | 枚举类 | enums/XxxStrategyEnum.java | 添加策略类型 |
| 2 | 策略实现 | .../XxxStrategyImpl.java | 实现策略接口 |
| 3 | 单元测试 | test/.../XxxStrategyTest.java | 验证功能 |

**业务实体扩展**：
| 序号 | 文件类型 | 文件路径 | 说明 |
|-----|---------|---------|------|
| 1 | DO 实体 | dal/dataobject/XxxDO.java | 数据实体 |
| 2 | Mapper | dal/mysql/XxxMapper.java | 数据访问 |
| 3 | Service 接口 | service/XxxService.java | 业务接口 |
| 4 | Service 实现 | service/XxxServiceImpl.java | 业务实现 |
| 5 | Controller | controller/XxxController.java | HTTP 接口 |
| 6 | VO 类 | controller/.../vo/*.java | 请求/响应对象 |
| 7 | 错误码 | enums/ErrorCodeConstants.java | 错误码定义 |
| 8 | SQL 脚本 | `script/sql/` 下按 `db-designer.md` 命名的脚本 | 建表语句 |

### 步骤 3：设计实现细节
针对每个需要创建的文件，说明：
- 类的继承关系
- 需要实现的方法
- 关键业务逻辑
- 需要注意的规范

### 步骤 4：验证扩展完整性
确保扩展符合以下检查项：
- [ ] 代码风格符合项目规范（注解、命名、注释）
- [ ] 错误处理完整，使用项目错误码
- [ ] 事务处理正确（@Transactional 使用）
- [ ] 权限控制配置（@PreAuthorize）
- [ ] 单元测试覆盖核心逻辑
- [ ] `mvn` 编译通过（在 `yudao-module-{module}` 下执行 `mvn test-compile` 返回码 0）

> 完整约束见 [crud-designer.md §生成后](../design/crud-designer.md)。

## 输出要求

### 输出格式
请按以下格式输出扩展实现：

#### 1. 文件清单
列出所有需要创建/修改的文件及其作用。

#### 2. 实现代码
为每个文件提供完整代码，格式如下：

```java
// 文件：{相对路径}
// 说明：{文件作用说明}

package {完整包名};

// imports...

/**
 * {类说明}
 *
 * @author {作者}
 */
{类定义}
```

#### 3. 配置变更
说明需要修改的配置文件（如 pom.xml、application.yml）。

#### 4. 数据库变更
如果需要新建表，提供建表 SQL。

#### 5. 测试用例
提供核心功能的单元测试代码。

#### 6. 使用示例
提供扩展功能的使用示例代码。
```

---

## 三、实际示例

### 示例 1：新增短信渠道

**提示词输入：**

```markdown
## 角色

你是一位资深的 Java 架构师，精通 Spring Boot、MyBatis-Plus、设计模式，熟悉 yudao-vue-pro 项目架构。

## 上下文

### 目标模块
- 模块名称：system
- 模块路径：yudao-module-system
- Skill 文档：docs/modules/system/code-patterns.md

### 扩展需求
- 扩展类型：渠道扩展
- 具体需求：新增一个短信渠道（下文以「XX 云」代指厂商），支持发送短信、解析发送状态、查询短信模板

### 参考实现
请参考模块中已有的类似实现：
- 七牛云实现：framework/sms/core/client/impl/QiniuSmsClient.java
- 腾讯云实现：framework/sms/core/client/impl/TencentSmsClient.java
- 工厂：framework/sms/core/client/impl/SmsClientFactoryImpl.java

## 分析步骤

请按照扩展模块提示词模板的分析步骤进行分析。

## 输出要求

请提供完整的 XX 云短信渠道扩展实现。
```

**预期输出关键内容：**

#### 1. 文件清单

| 序号 | 文件类型 | 文件路径 | 说明 |
|-----|---------|---------|------|
| 1 | 枚举修改 | framework/sms/core/enums/SmsChannelEnum.java | 添加短信渠道编码 |
| 2 | 客户端类 | framework/sms/core/client/impl/XxYunSmsClient.java | XX 云短信客户端 |
| 3 | 工厂修改 | framework/sms/core/client/impl/SmsClientFactoryImpl.java | 注册客户端 |
| 4 | 单元测试 | test/.../XxYunSmsClientTest.java | 测试用例 |

短信渠道没有独立的配置类：渠道配置统一使用 `SmsChannelProperties`（`apiKey`、`apiSecret`、`signature`、`callbackUrl`），由后台「短信管理 → 短信渠道」维护。

#### 2. 核心代码示例

```java
// 文件：framework/sms/core/client/impl/XxYunSmsClient.java
// 说明：XX 云短信客户端

package cn.sailstack.module.system.framework.sms.core.client.impl;

import cn.sailstack.framework.common.core.KeyValue;
import cn.sailstack.framework.common.util.date.LocalDateTimeUtils;
import cn.sailstack.module.system.framework.sms.core.client.dto.SmsReceiveRespDTO;
import cn.sailstack.module.system.framework.sms.core.client.dto.SmsSendRespDTO;
import cn.sailstack.module.system.framework.sms.core.client.dto.SmsTemplateRespDTO;
import cn.sailstack.module.system.framework.sms.core.enums.SmsTemplateAuditStatusEnum;
import cn.sailstack.module.system.framework.sms.core.property.SmsChannelProperties;
import lombok.extern.slf4j.Slf4j;

import java.util.Collections;
import java.util.List;

/**
 * XX 云短信客户端
 */
@Slf4j
public class XxYunSmsClient extends AbstractSmsClient {

    public XxYunSmsClient(SmsChannelProperties properties) {
        super(properties);
        Assert.hasText(properties.getApiKey(), "apiKey 不能为空");
        Assert.hasText(properties.getApiSecret(), "apiSecret 不能为空");
    }

    @Override
    public SmsSendRespDTO sendSms(Long logId, String mobile, String apiTemplateId,
                                  List<KeyValue<String, Object>> templateParams) throws Throwable {
        // 1. 组装请求参数，调用 XX 云短信 API
        // 2. 根据响应结果，组装发送结果
        return new SmsSendRespDTO().setSuccess(true).setSerialNo("厂商返回的发送流水号");
    }

    @Override
    public List<SmsReceiveRespDTO> parseSmsReceiveStatus(String text) {
        // 解析厂商回调的发送状态，逐条组装接收结果
        SmsReceiveRespDTO resp = new SmsReceiveRespDTO()
                .setSuccess(true)                                 // 是否接收成功
                .setErrorMsg(null)                                // 失败时的错误信息
                .setMobile("手机号")
                .setReceiveTime(LocalDateTimeUtils.ofEpochSecond(0L)) // 状态报告时间
                .setSerialNo("厂商发送流水号")
                .setLogId(0L);                                    // 对应 sendSms 的 logId
        return Collections.singletonList(resp);
    }

    @Override
    public SmsTemplateRespDTO getSmsTemplate(String apiTemplateId) throws Throwable {
        // 调用 XX 云查询模板 API，查询失败时返回 null
        return new SmsTemplateRespDTO()
                .setId(apiTemplateId)
                .setContent("模板内容")
                .setAuditStatus(SmsTemplateAuditStatusEnum.SUCCESS.getStatus());
    }

}
```

#### 3. 枚举注册

```java
// 在 SmsChannelEnum.java 中添加
XX_YUN("XX_YUN", "XX 云"),
```

#### 4. 工厂注册

```java
// 在 SmsClientFactoryImpl 的 createSmsClient 方法中添加
case XX_YUN: return new XxYunSmsClient(properties);
```

注意：`SmsClientFactoryImpl` 构造方法会遍历 `SmsChannelEnum` 的全部渠道创建默认客户端，因此新增枚举后必须同步添加 switch 分支，否则应用启动时抛出 `IllegalArgumentException`。

---

### 示例 2：新增 AI 平台

> Claude（Anthropic）、Gemini、Ollama、Grok、DeepSeek、通义千问、豆包等平台已内置，完整清单见 `AiPlatformEnum`，无需重复接入。下例以假设的「XX 云」平台演示新增写法，代码与仓库中 Grok 的真实实现保持一致。

**提示词输入：**

```markdown
## 角色

你是一位资深的 Java 架构师，精通 Spring Boot、Spring AI、设计模式，熟悉 yudao-vue-pro 项目架构。

## 上下文

### 目标模块
- 模块名称：ai1
- 模块路径：yudao-module-ai1-springai
- Skill 文档：docs/modules/ai1/code-patterns.md

### 扩展需求
- 扩展类型：平台扩展
- 具体需求：新增 XX 云平台（OpenAI 协议兼容），需要支持对话模型和向量模型

### 参考实现
请参考模块中已有的类似实现：
- Grok（OpenAI 协议兼容）：framework/ai/core/model/grok/GrokChatModel.java
- Kimi（DeepSeek 协议兼容）：framework/ai/core/model/moonshot/MoonshotChatModel.java
- 自动配置：framework/ai/config/AiAutoConfiguration.java
- 模型工厂：framework/ai/core/model/AiModelFactoryImpl.java

## 分析步骤

请按照扩展模块提示词模板的分析步骤进行分析。

## 输出要求

请提供完整的 XX 云平台扩展实现。
```

**预期输出关键内容：**

#### 1. 文件清单

| 序号 | 文件类型 | 文件路径 | 说明 |
|-----|---------|---------|------|
| 1 | 枚举修改 | enums/model/AiPlatformEnum.java | 添加 XX 平台 |
| 2 | 模型类 | framework/ai/core/model/xx/XxChatModel.java | XX 云对话模型 |
| 3 | 配置属性 | framework/ai/config/YudaoAiProperties.java | 添加 XX 云提供方配置 |
| 4 | 自动配置 | framework/ai/config/AiAutoConfiguration.java | 添加 XX 云默认模型 Bean 与构建方法 |
| 5 | 工厂修改 | framework/ai/core/model/AiModelFactoryImpl.java | 按密钥创建模型、获取默认模型 |

#### 2. 核心代码示例

```java
// 文件：enums/model/AiPlatformEnum.java（修改）
// 说明：添加 XX 平台。platform 值与枚举名一致（全大写），会持久化到 ai1_model_provider、ai1_model 的 platform 字段

XX("XX", "XX 云"), // 新增
```

```java
// 文件：framework/ai/core/model/xx/XxChatModel.java
// 说明：XX 云对话模型，兼容 OpenAI 接口，复用 OpenAiChatModel

package cn.sailstack.module.ai1.framework.ai.core.model.xx;

import cn.sailstack.module.ai1.framework.ai.core.model.openai.OpenAiDelegateChatModel;
import lombok.extern.slf4j.Slf4j;
import org.springframework.ai.chat.model.ChatModel;

@Slf4j
public class XxChatModel extends OpenAiDelegateChatModel {

    public static final String BASE_URL = "https://api.xx.com";
    public static final String COMPLETE_PATH = "/v1/chat/completions";
    public static final String MODEL_DEFAULT = "xx-chat";

    public XxChatModel(ChatModel openAiChatModel) {
        super(openAiChatModel);
    }

}
```

```java
// 文件：framework/ai/config/YudaoAiProperties.java（修改）
// 说明：添加 XX 云提供方，对应配置项 yudao.ai1.xx.chat.*

/**
 * XX 云
 */
private ChatProvider xx;
```

```java
// 文件：framework/ai/config/AiAutoConfiguration.java（修改）
// 说明：添加 XX 云默认模型 Bean（yudao.ai1.xx.chat.enable=true 时生效）与构建方法

@Bean
@ConditionalOnProperty(value = "yudao.ai1.xx.chat.enable", havingValue = "true")
public XxChatModel xxChatClient(YudaoAiProperties yudaoAiProperties) {
    YudaoAiProperties.Chat properties = yudaoAiProperties.getXx().getChat();
    return buildXxChatClient(properties);
}

public XxChatModel buildXxChatClient(YudaoAiProperties.Chat properties) {
    if (StringUtils.isEmpty(properties.getModel())) {
        properties.setModel(XxChatModel.MODEL_DEFAULT);
    }
    OpenAiChatModel openAiChatModel = OpenAiChatModel.builder()
            .options(OpenAiChatOptions.builder()
                    .baseUrl(buildOpenAiBaseUrl(StringUtils.defaultIfBlank(properties.getBaseUrl(), XxChatModel.BASE_URL),
                            XxChatModel.COMPLETE_PATH))
                    .apiKey(properties.getApiKey())
                    .model(properties.getModel())
                    .temperature(properties.getTemperature())
                    .maxTokens(properties.getMaxTokens())
                    .topP(properties.getTopP())
                    .build())
            .toolCallingManager(getToolCallingManager())
            .build();
    return new XxChatModel(openAiChatModel);
}
```

```java
// 文件：framework/ai/core/model/AiModelFactoryImpl.java（修改）
// 说明：在 buildChatModel、getDefaultChatModel、getOrCreateEmbeddingModel 三个 switch 中各加一个分支

// buildChatModel：按后台配置的密钥、地址创建
case XX:
    return buildXxChatModel(apiKey, url);

// getDefaultChatModel：取 application.yaml 中启用的默认模型 Bean
case XX:
    return SpringUtil.getBean(XxChatModel.class);

// getOrCreateEmbeddingModel：XX 云兼容 OpenAI 协议，向量模型直接复用已有方法
case XX:
    return buildOpenAiEmbeddingModel(apiKey, url, model);

// 新增方法：
private XxChatModel buildXxChatModel(String apiKey, String url) {
    YudaoAiProperties.Chat properties = new YudaoAiProperties.Chat()
            .setBaseUrl(url)
            .setApiKey(apiKey);
    return new AiAutoConfiguration().buildXxChatClient(properties);
}
```

#### 3. 使用示例

平台、密钥和模型都在管理后台配置，不需要写 SQL 或改代码：

- `ai1_model_provider`：新增 XX 云的供应商，`platform` 为 `XX`，填写 `api_key`，可按需填写 `url`
- `ai1_model`：新增对话模型，`platform` 为 `XX`、`type` 为对话类型，`provider_id` 关联上面的供应商

```java
// 平台取自供应商的 platform；密钥、地址取自 ai1_model_provider，模型按平台 + 密钥 + 地址缓存
@Resource
private AiModelService modelService;

public void chat(Long modelId) {
    ChatModel chatModel = modelService.getChatModel(modelId);
    ChatResponse response = chatModel.call(new Prompt("你好"));
}
```

---

### 示例 3：新增文件存储（阿里云 OSS）

> 阿里云 OSS、腾讯云 COS、七牛云、MinIO 等都兼容 S3 协议，直接新建 `FileStorageEnum.S3` 类型的文件配置、把 endpoint 指向对应服务，即可复用 `S3FileClient`，无需新增客户端。下例演示的是必须使用厂商 SDK 时，新增存储类型的写法。

**提示词输入：**

```markdown
## 角色

你是一位资深的 Java 架构师，精通 Spring Boot、云存储、设计模式，熟悉 yudao-vue-pro 项目架构。

## 上下文

### 目标模块
- 模块名称：infra
- 模块路径：yudao-module-infra
- Skill 文档：docs/modules/infra/code-patterns.md

### 扩展需求
- 扩展类型：渠道扩展
- 具体需求：新增阿里云 OSS 文件存储支持，必须使用阿里云 OSS 原生 SDK 对接

### 参考实现
请参考模块中已有的类似实现：
- S3 存储：framework/file/core/client/s3/S3FileClient.java
- 本地存储：framework/file/core/client/local/LocalFileClient.java
- 存储器枚举：framework/file/core/enums/FileStorageEnum.java

## 分析步骤

请按照扩展模块提示词模板的分析步骤进行分析。

## 输出要求

请提供完整的阿里云 OSS 文件存储扩展实现。
```

**预期输出关键内容：**

#### 1. 文件清单

| 序号 | 文件类型 | 文件路径 | 说明 |
|-----|---------|---------|------|
| 1 | 配置类 | framework/file/core/client/AliyunOssFileClientConfig.java | OSS 配置 |
| 2 | 客户端类 | framework/file/core/client/AliyunOssFileClient.java | OSS 客户端 |
| 3 | 枚举修改 | framework/file/core/enums/FileStorageEnum.java | 添加存储类型 |

#### 2. 核心代码示例

```java
// 文件：framework/file/core/client/AliyunOssFileClientConfig.java
// 说明：阿里云 OSS 配置类

package cn.sailstack.module.infra.framework.file.core.client;

import lombok.Data;
import jakarta.validation.constraints.NotBlank;

/**
 * 阿里云 OSS 文件客户端配置
 *
 * @author 芋道源码
 */
@Data
public class AliyunOssFileClientConfig implements FileClientConfig {

    /**
     * Endpoint，如 oss-cn-hangzhou.aliyuncs.com
     */
    @NotBlank(message = "Endpoint 不能为空")
    private String endpoint;

    /**
     * Access Key ID
     */
    @NotBlank(message = "Access Key ID 不能为空")
    private String accessKeyId;

    /**
     * Access Key Secret
     */
    @NotBlank(message = "Access Key Secret 不能为空")
    private String accessKeySecret;

    /**
     * Bucket 名称
     */
    @NotBlank(message = "Bucket 不能为空")
    private String bucketName;

    /**
     * 自定义域名（可选）
     */
    private String domain;

    /**
     * 存储路径前缀
     */
    private String basePath = "";
}
```

```java
// 文件：framework/file/core/client/AliyunOssFileClient.java
// 说明：阿里云 OSS 文件客户端实现

package cn.sailstack.module.infra.framework.file.core.client;

import com.aliyun.oss.OSS;
import com.aliyun.oss.OSSClientBuilder;
import com.aliyun.oss.model.OSSObject;
import com.aliyun.oss.model.ObjectMetadata;
import com.aliyun.oss.model.PutObjectRequest;
import lombok.extern.slf4j.Slf4j;
import org.apache.commons.lang3.StringUtils;
import org.apache.commons.lang3.Strings;
import org.springframework.util.StreamUtils;

import java.io.ByteArrayInputStream;
import java.io.IOException;
import java.io.UncheckedIOException;
import java.time.Instant;
import java.util.Date;

/**
 * 阿里云 OSS 文件客户端
 *
 * @author 芋道源码
 */
@Slf4j
public class AliyunOssFileClient extends AbstractFileClient<AliyunOssFileClientConfig> {

    private OSS ossClient;

    public AliyunOssFileClient(Long id, AliyunOssFileClientConfig config) {
        super(id, config);
    }

    @Override
    protected void doInit() {
        // 创建 OSS 客户端
        this.ossClient = new OSSClientBuilder().build(
                config.getEndpoint(),
                config.getAccessKeyId(),
                config.getAccessKeySecret()
        );
    }

    @Override
    public String upload(byte[] content, String path, String type) {
        // 1. 构建完整路径
        String fullPath = buildFullPath(path);

        // 2. 上传文件
        PutObjectRequest request = new PutObjectRequest(
                config.getBucketName(),
                fullPath,
                new ByteArrayInputStream(content)
        );
        ObjectMetadata metadata = new ObjectMetadata();
        metadata.setContentType(type);
        request.setMetadata(metadata);
        ossClient.putObject(request);

        // 3. 返回访问 URL
        return buildUrl(fullPath);
    }

    @Override
    public void delete(String path) {
        String fullPath = buildFullPath(path);
        ossClient.deleteObject(config.getBucketName(), fullPath);
    }

    @Override
    public byte[] getContent(String path) {
        String fullPath = buildFullPath(path);
        try (OSSObject object = ossClient.getObject(config.getBucketName(), fullPath)) {
            return StreamUtils.copyToByteArray(object.getObjectContent());
        } catch (IOException e) {
            throw new UncheckedIOException(e);
        }
    }

    @Override
    public String presignGetUrl(String url, Integer expirationSeconds) {
        // 1. 将 url 转换为对象路径：完整访问地址去掉域名前缀，相对路径拼接存储路径前缀
        String domainPrefix = config.getDomain() + "/";
        String fullPath = url.startsWith(domainPrefix)
                ? Strings.CS.removeStart(url, domainPrefix)
                : buildFullPath(url);
        // 2. 生成 GET 预签名地址
        int expireSeconds = expirationSeconds != null ? expirationSeconds : 3600;
        return ossClient.generatePresignedUrl(
                config.getBucketName(),
                fullPath,
                Date.from(Instant.now().plusSeconds(expireSeconds))
        ).toString();
    }

    /**
     * 构建完整路径
     */
    private String buildFullPath(String path) {
        String basePath = config.getBasePath();
        return StringUtils.isNotBlank(basePath) ? basePath + "/" + path : path;
    }

    /**
     * 构建访问 URL
     */
    private String buildUrl(String path) {
        String domain = config.getDomain();
        if (StringUtils.isNotBlank(domain)) {
            return domain + "/" + path;
        }
        return String.format("https://%s.%s/%s",
                config.getBucketName(),
                config.getEndpoint(),
                path);
    }
}
```

#### 3. 枚举注册

```java
// 文件：framework/file/core/enums/FileStorageEnum.java（修改）
// 说明：添加阿里云 OSS 存储类型

public enum FileStorageEnum {

    DB(1, DBFileClientConfig.class, DBFileClient.class),

    LOCAL(10, LocalFileClientConfig.class, LocalFileClient.class),
    FTP(11, FtpFileClientConfig.class, FtpFileClient.class),
    SFTP(12, SftpFileClientConfig.class, SftpFileClient.class),

    S3(20, S3FileClientConfig.class, S3FileClient.class),
    ALIYUN_OSS(21, AliyunOssFileClientConfig.class, AliyunOssFileClient.class), // 新增
    ;

    // ...
}
```

#### 4. 依赖添加

```xml
<!-- 1. yudao-dependencies/pom.xml：<properties> 中声明版本 -->
<aliyun-sdk-oss.version>3.17.1</aliyun-sdk-oss.version>

<!-- 2. yudao-dependencies/pom.xml：<dependencyManagement> 中统一管理 -->
<dependency>
    <groupId>com.aliyun.oss</groupId>
    <artifactId>aliyun-sdk-oss</artifactId>
    <version>${aliyun-sdk-oss.version}</version>
</dependency>

<!-- 3. yudao-module-infra/pom.xml：只引 groupId / artifactId，不写版本 -->
<dependency>
    <groupId>com.aliyun.oss</groupId>
    <artifactId>aliyun-sdk-oss</artifactId>
</dependency>
```

---

## 四、关键参数说明

### 扩展类型参数

| 参数名 | 可选值 | 说明 |
|-------|-------|------|
| 扩展类型 | `渠道扩展` | 新增外部服务接入，如支付渠道、存储类型 |
| | `策略扩展` | 新增策略实现，如数据权限规则 |
| | `业务实体扩展` | 新增完整业务功能，需要 DO/Mapper/Service/Controller |

### 模块路径参数

| 模块 | 路径 | Skill 文档 |
|-----|------|-----------|
| system | yudao-module-system | docs/modules/system/code-patterns.md |
| infra | yudao-module-infra | docs/modules/infra/code-patterns.md |
| pay | yudao-module-pay | docs/modules/pay/code-patterns.md |
| member | yudao-module-member | docs/modules/member/code-patterns.md |
| mall | yudao-module-mall | docs/modules/mall/code-patterns.md |
| im | yudao-module-im | docs/modules/im/code-patterns.md |
| ai1 | yudao-module-ai1-springai | docs/modules/ai1/code-patterns.md |

### 命名规范参数

| 类型 | 命名规范 | 示例 |
|-----|---------|------|
| 枚举类 | XxxEnum | SmsChannelEnum |
| 配置类 | XxxConfig/XxxClientConfig | S3FileClientConfig |
| 客户端类 | XxxClient | QiniuSmsClient |
| 抽象类 | AbstractXxx | AbstractSmsClient |
| DO 实体 | XxxDO | NoticeDO |
| Mapper | XxxMapper | NoticeMapper |
| Service 接口 | XxxService | NoticeService |
| Service 实现 | XxxServiceImpl | NoticeServiceImpl |
| Controller | XxxController | NoticeController |
| VO 请求 | XxxSaveReqVO/XxxPageReqVO | NoticeSaveReqVO |
| VO 响应 | XxxRespVO | NoticeRespVO |

### 注解规范

| 层级 | 必备注解 |
|-----|---------|
| Controller | `@RestController`, `@RequestMapping`, `@Validated`, `@Tag` |
| Service | `@Service`, `@Validated` |
| ServiceImpl | `@Service`, `@Validated`, `@Slf4j` |
| Mapper | `@Mapper` |
| DO | `@TableName`, `@Data`, `@Builder` |

---

## 五、最佳实践

### 1. 渠道/平台扩展最佳实践

```markdown
**遵循策略模式 + 工厂模式**

1. **抽象公共逻辑**
   - 如果有多种实现方式（如扫码、APP、H5），创建抽象类封装公共逻辑
   - 参考：AbstractSmsClient、AbstractFileClient

2. **配置类设计**
   - 使用 JSR-303 注解校验必填字段
   - 敏感信息考虑加密存储
   - 支持沙箱环境配置

3. **客户端实现**
   - 继承 AbstractXxxClient，实现 doInit() 和业务方法
   - 使用 try-catch 处理异常，记录日志
   - 回调处理必须验证签名

4. **工厂注册**
   - 在工厂构造函数或静态块中注册
   - 使用反射创建实例，支持配置热刷新

5. **测试覆盖**
   - 测试正常流程
   - 测试异常情况
   - 测试签名验证
```

### 2. 策略扩展最佳实践

```markdown
**遵循策略模式**

1. **规则定义**
   - 新增规则时，先明确规则生效的表范围

2. **规则实现**
   - 实现 DataPermissionRule 接口的所有方法
   - getTableNames() 返回需要生效的表名
   - getExpression(tableName, tableAlias) 生成对应的 WHERE / OR 过滤条件

3. **Spring 注册**
   - 使用 @Bean 注解注册，Spring 自动注入
   - DataPermissionRuleFactoryImpl 通过构造注入 List<DataPermissionRule> 自动收集

4. **参考实现**
   - 部门数据权限规则：DeptDataPermissionRule（注册于 YudaoDeptDataPermissionAutoConfiguration）
```

### 3. 业务实体扩展最佳实践

```markdown
**遵循分层架构**

1. **DO 实体设计**
   - 继承 BaseDO 获得通用字段
   - 使用 @TableName 指定表名
   - 使用 @TableId 指定主键

2. **Mapper 设计**
   - 继承 BaseMapperX 获得通用 CRUD
   - 使用 LambdaQueryWrapper 构建查询
   - 分页返回 PageResult<XxxDO>

3. **Service 设计**
   - 接口定义业务方法
   - 实现类使用 @Transactional 控制事务
   - 使用 exception(ERROR_CODE) 抛出业务异常

4. **Controller 设计**
   - 使用 @PreAuthorize 控制权限
   - 使用 @Validated 校验参数
   - 返回 CommonResult<Xxx> 统一格式

5. **错误码管理**
   - 在 ErrorCodeConstants 中定义
   - 格式：1-XXX-YYY-ZZZ（模块-子模块-功能-具体错误）

6. **SQL 脚本**
   - 包含建表语句
   - 包含初始数据（如需要）
   - 字段添加注释
```

### 4. 通用最佳实践

```markdown
1. **代码风格一致**
   - 参考 Alibaba Java 编码规范
   - 使用项目统一的格式化配置

2. **异常处理**
   - 使用项目错误码体系
   - 记录完整错误日志
   - 用户友好的错误提示

3. **事务管理**
   - 写操作使用 @Transactional
   - 注意事务传播行为
   - 避免大事务

4. **性能优化**
   - 合理使用缓存
   - 避免循环查询数据库
   - 使用批量操作

5. **安全考虑**
   - 敏感信息加密
   - 权限校验
   - SQL 注入防护

6. **文档完善**
   - 类和方法添加 JavaDoc
   - 复杂逻辑添加注释
   - 更新 README 或使用文档
```

---

## 六、常见问题

### Q1: 扩展后如何测试？

```markdown
1. **单元测试**
   - 创建 test 类，使用 @SpringBootTest
   - Mock 外部依赖（如第三方 SDK）
   - 测试核心业务逻辑

2. **集成测试**
   - 使用测试配置连接测试环境
   - 验证完整流程

3. **手工测试**
   - 启动项目，通过 Postman 测试接口
   - 检查数据库记录
```

### Q2: 如何处理第三方 SDK 依赖？

```markdown
1. 在模块 pom.xml 中添加依赖
2. 检查依赖冲突，使用 exclusion 排除
3. 将 SDK 初始化逻辑放在 Client 的 doInit() 方法中
4. 使用 try-with-resources 或手动关闭资源
```

### Q3: 扩展功能如何配置？

```markdown
1. **数据库配置**
   - 在管理后台添加配置记录
   - 配置 JSON 字段存储客户端配置

2. **配置文件配置**
   - 在 application.yml 中添加
   - 使用 @ConfigurationProperties 绑定

3. **动态配置**
   - 支持管理后台修改
   - 使用缓存 + 刷新机制
```

---

## 七、文档版本

| 版本 | 日期 | 说明 |
|-----|------|------|
| 1.0.0 | 2026-03-18 | 初始版本，基于 pay/ai/infra/bpm 四个模块提炼 |
| 1.1.0 | 2026-11-26 | 示例调整为 system/infra 模块，移除未引入模块的引用 |

---

**相关文档：**
- [CLAUDE.md 规范总索引](../../CLAUDE.md)
- [模块代码模式文档](../../docs/)
- [代码模式文档](../design/patterns/)