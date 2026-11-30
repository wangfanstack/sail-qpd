# 注意事项与已知坑点（ai1）

> 适用于合并后的 `yudao-module-ai1-springai`。原 `ai` 模块已并入，接口统一为 `/ai1/*`，表统一为 `ai1_*`；旧文档中的 `/ai/*`、`ai_*` 与 `Ai1*` 类名不再适用。

## 1. 参数校验

本仓库是 Java 17 + Spring Boot 3.5.15，校验体系为 `jakarta.validation`。新增 VO / Controller 一律使用 `jakarta.validation.constraints` 与 `jakarta.validation.Valid`。

- 若某个接口的 `@NotBlank` / `@NotNull` 看起来没生效，先检查 VO 的 import 是不是遗留的 `javax.validation`；两种命名空间并存时，运行时验证器只认其中一种。
- Controller / Service 类上要有 `@Validated`，请求体参数加 `@Valid`；方法级约束（`@Min` / `@Max`）同样依赖类级 `@Validated`。
- 分页参数统一继承 `PageParam`，不要自建 `pageNo/pageSize` 字段。

## 2. 会话流与 SSE

### 2.1 Redis Stream 必须用 Redisson 原生 RStream + StringCodec

`AiSessionStreamRuntime` 的类注释写明两条硬约束：

1. 项目统一 `RedisTemplate` 的 JSON 序列化会破坏 Stream 字段，读写必须用 `redissonClient.getStream(..., StringCodec.INSTANCE)`；
2. 不要用 Spring Data 的 `opsForStream`，Redisson 适配层在阻塞读取无数据时会抛 `ClassCastException`，阻塞超过命令超时还会占满连接池。

任务字段 `tenantId`、`messageId`、`agentId`、`sessionId`、`content` 一律按纯字符串存取。

### 2.2 SSE 的 data 必须是 JSON 字符串

`appendResult` 统一 `JsonUtils.toJsonString(data)` 后再写入结果流。直接发送含换行的文本会被 SSE 协议按 `data:` 行切分，前端内容错乱。

### 2.3 worker 与转发线程没有登录上下文

消费线程与 SSE 转发线程脱离 HTTP 请求，`TenantContextHolder` 无值。任务投递时携带 `tenantId`，worker 用 `TenantUtils.execute(tenantId, ...)` 还原；禁止用 `TenantUtils.executeIgnore` 绕过租户过滤。关闭多租户部署时任务不携带 tenantId，按空租户上下文执行。

### 2.4 停止与续传

- 停止意图写 `ai1:session:stop:{messageId}` 并发布 `ai1:session:stop` Topic；执行节点在生成循环中检查，排队中的任务也要能被取消。
- 续传按 `lastEventId` 从结果流回放，不能重新生成；结果流 TTL 到期后应返回明确错误，而不是空流。
- 助手消息落库与结果流写入不是同一事务：先保证消息状态机（生成中 / 成功 / 失败 / 停止）可收敛，再考虑流式体验。

## 3. 知识库与向量

### 3.1 租户隔离靠「先查库、再检索」

向量库本身没有租户隔离。检索前必须先按当前租户查出 `AiKnowledgeDO`，再用其 `id` 构造过滤条件；禁止直接使用外部传入的知识库编号或集合名。

### 3.2 向量过滤字段

`AiKnowledgeSearchServiceImpl#searchVector` 使用 `FilterExpressionBuilder.eq(VECTOR_STORE_METADATA_KNOWLEDGE_ID, knowledgeId)` 过滤，向量库实例按嵌入模型创建 / 缓存。改嵌入模型会导致向量空间不兼容，必须重建该知识库的向量。

### 3.3 删除与重建

删除知识库 / 文档时，MySQL 逻辑删除与向量删除不是同一事务；重建索引前先确认旧向量已清理，避免「已删除分段仍被召回」。召回结果要按 `chunkId` 回查 MySQL，过滤掉已删除或不属于本库的向量。

## 4. 工具装配

- 运行时只依赖 `AiToolProvider`，不要直接 new 具体工具实现。
- 每个提供方都要按**会话用户**复核资源可用性（下架、停用、无权时返回空列表），不能只依赖保存 Agent 时的校验。
- 工具执行异常不要向上抛到 SSE 主流程；记录到请求日志并在结果中返回可展示的错误。
- 新增工具时同时考虑 `getSystemPrompt`：模型需要知道工具的存在与使用边界。

## 5. 创作与市场

- 创作类接口分「我的」与管理端两套：`*-my` 只按登录用户过滤；管理端接口必须加 `@PreAuthorize("ai1:<域>:<操作>")`。
- 市场列表只返回 `public_status = true` 且状态可用的数据；详情同样要校验公开状态，不能只靠前端隐藏。
- 异步任务（视频 / 音乐 / Midjourney / Suno / 短剧）必须做幂等：同一上游任务重复回调只更新一次；「结果未知」要有确认失败或重新同步的入口。
- 文件产物统一走 infra 文件服务，数据库只存 URL；不要在本模块落本地大文件。

## 6. 配置与安全

- 供应商、模型、MCP 的密钥支持 `${ENV}` 占位符，只在调用前解析；接口响应、日志、异常信息不得输出解析后的密钥。
- 修改模型 / 供应商配置会改变缓存指纹，旧客户端实例不会被主动关闭；确认没有长连接泄漏。
- 新增 `@KeySequence("ai1_xxx_seq")` 仅用于 Oracle / PostgreSQL / Kingbase / DB2 / H2；MySQL 使用自增，不要手工赋值 id。

## 7. 文档与路径

- 所有接口前缀为 `/ai1/*`，权限为 `ai1:*`；旧 `ai` 模块的 `/ai/*`、`ai:*`、`ai_*` 仅存在于归档文档与历史库。
- 完整端点以 [api-reference.md](api-reference.md) 为准；业务说明见各 `api-*.md`，两者冲突时以代码与 api-reference 为准。
