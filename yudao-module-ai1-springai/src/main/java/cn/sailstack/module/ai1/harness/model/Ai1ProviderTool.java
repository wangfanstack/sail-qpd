
package cn.sailstack.module.ai1.harness.model;

import cn.sailstack.framework.common.util.json.JsonUtils;
import cn.sailstack.module.ai1.controller.admin.model.vo.provider.Ai1ProviderConnectRespVO;
import cn.sailstack.module.ai1.harness.llm.Ai1LlmModelFactory;
import lombok.AllArgsConstructor;
import lombok.Data;
import lombok.extern.slf4j.Slf4j;
import org.apache.commons.lang3.StringUtils;
import org.springframework.stereotype.Component;

import java.net.URI;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.time.Duration;
import java.util.List;
import java.util.Map;

import static cn.sailstack.framework.common.exception.util.ServiceExceptionUtils.exception;
import static cn.sailstack.framework.common.util.collection.CollectionUtils.convertList;
import static cn.sailstack.module.ai1.enums.Ai1ErrorCodeConstants.PROVIDER_REMOTE_MODEL_EMPTY;
import static cn.sailstack.module.ai1.enums.Ai1ErrorCodeConstants.PROVIDER_REMOTE_MODEL_LOAD_FAIL;
import static cn.sailstack.module.ai1.harness.llm.Ai1LlmModelFactory.normalizeBaseUrl;

/**
 * AI1 供应商工具：面向 OpenAI 兼容接口的原始 HTTP 探测
 *
 * 1. testConnect：GET /models 优先、回退 POST /chat/completions 的连通测试
 * 2. listModels：拉取 GET /models 返回的模型标识
 *
 * 入参为已解析 ${ENV} 占位符的地址、密钥、Header，不感知供应商的存储与租户归属
 */
@Component
@Slf4j
public class Ai1ProviderTool {

    /**
     * HTTP 连接超时，单位：毫秒
     */
    private static final int CONNECT_TIMEOUT = 5000;

    /**
     * HTTP 读取超时，单位：毫秒
     */
    private static final int READ_TIMEOUT = 8000;

    /**
     * HTTP 状态码
     */
    private static final int HTTP_OK = 200;
    private static final int HTTP_UNAUTHORIZED = 401;
    private static final int HTTP_FORBIDDEN = 403;

    /**
     * 请求头
     */
    private static final String HEADER_ACCEPT = "Accept";
    private static final String HEADER_CONTENT_TYPE = "Content-Type";
    private static final String CONTENT_TYPE_JSON = "application/json";

    /**
     * 连通测试回退时的最小会话请求体
     */
    private static final String CONNECT_CHAT_BODY =
            "{\"model\":\"test\",\"messages\":[{\"role\":\"user\",\"content\":\"hi\"}]}";

    /**
     * JDK HTTP 客户端
     *
     * 连接池由 HttpClient 内部管理，避免每次请求重新创建客户端。
     */
    private static final HttpClient HTTP_CLIENT = HttpClient.newBuilder()
            .connectTimeout(Duration.ofMillis(CONNECT_TIMEOUT))
            .build();

    /**
     * 连通测试：GET /models 优先；失败（认证错误除外）时，回退 POST /chat/completions
     *
     * @param baseUrl 接口地址
     * @param apiKey API 密钥
     * @param headers 请求 Header
     * @return 测试结果
     */
    public Ai1ProviderConnectRespVO testConnect(String baseUrl, String apiKey,
                                                Map<String, String> headers) {
        long startTime = System.currentTimeMillis();
        String url = normalizeBaseUrl(baseUrl);

        // 1. 主校验：GET /models
        HttpOutcome models = executeRequest("GET", url + "/models",
                apiKey, headers, null);

        if (models.getHttpCode() == HTTP_OK) {
            return buildConnectResult(true, HTTP_OK,
                    "连通正常：GET /models 返回 HTTP 200", startTime);
        }

        if (isAuthFail(models.getHttpCode())) {
            return buildConnectResult(false, models.getHttpCode(),
                    "认证失败：GET /models 返回 HTTP "
                            + models.getHttpCode() + "，请检查 API 密钥", startTime);
        }

        // 2. 回退：POST /chat/completions
        HttpOutcome chat = executeRequest("POST", url + "/chat/completions",
                apiKey, headers, CONNECT_CHAT_BODY);

        if (chat.getHttpCode() == HTTP_OK) {
            return buildConnectResult(true, HTTP_OK,
                    "GET /models 不可用（HTTP " + models.getHttpCode()
                            + "），回退 POST /chat/completions 连通正常：HTTP 200",
                    startTime);
        }

        if (isAuthFail(chat.getHttpCode())) {
            return buildConnectResult(false, chat.getHttpCode(),
                    "认证失败：POST /chat/completions 返回 HTTP "
                            + chat.getHttpCode() + "，请检查 API 密钥", startTime);
        }

        if (chat.getHttpCode() > 0) {
            return buildConnectResult(false, chat.getHttpCode(),
                    "服务可达但接口异常：GET /models HTTP "
                            + models.getHttpCode()
                            + "，POST /chat/completions HTTP "
                            + chat.getHttpCode(), startTime);
        }

        // 3. 两次均网络异常：合并报告
        String modelsMessage = StringUtils.isNotBlank(models.getMessage())
                ? "GET /models 失败：" + models.getMessage()
                : "GET /models 无响应";

        String chatMessage = StringUtils.isNotBlank(chat.getMessage())
                ? "POST /chat/completions 失败：" + chat.getMessage()
                : "POST /chat/completions 无响应";

        return buildConnectResult(false, 0,
                "连接失败：" + modelsMessage + "；" + chatMessage, startTime);
    }

    /**
     * 拉取远程模型标识列表：GET /models，解析 data[].id
     *
     * @param baseUrl 接口地址
     * @param apiKey API 密钥
     * @param headers 请求 Header
     * @return 模型标识列表
     */
    public List<String> listModels(String baseUrl, String apiKey,
                                   Map<String, String> headers) {
        // 1. 请求 GET /models
        String url = normalizeBaseUrl(baseUrl) + "/models";

        HttpOutcome outcome = executeRequest("GET", url,
                apiKey, headers, null);

        if (outcome.getHttpCode() != HTTP_OK) {
            log.warn("[listModels][地址({}) 模型拉取失败，httpCode({}) message({})]",
                    url, outcome.getHttpCode(), outcome.getMessage());
            throw exception(PROVIDER_REMOTE_MODEL_LOAD_FAIL);
        }

        // 2. 解析 data[].id
        List<String> models = parseModels(outcome.getBody());

        if (models == null) {
            log.warn("[listModels][地址({}) 模型数据解析失败，body({})]",
                    url, StringUtils.abbreviate(outcome.getBody(), 200));
            throw exception(PROVIDER_REMOTE_MODEL_LOAD_FAIL);
        }

        if (models.isEmpty()) {
            throw exception(PROVIDER_REMOTE_MODEL_EMPTY);
        }

        return models;
    }

    /**
     * 解析 GET /models 响应的 data[].id
     *
     * 响应不是 JSON 对象、或 data 存在但不是数组时，视为解析失败。
     *
     * @param body 响应体
     * @return 模型标识列表；解析失败返回 null
     */
    static List<String> parseModels(String body) {
        Map<String, Object> root = JsonUtils.parseMap(body);

        if (root == null) {
            return null;
        }

        Object data = root.get("data");

        if (data != null && !(data instanceof List)) {
            return null;
        }

        return convertList((List<?>) data, item -> {
            if (!(item instanceof Map)) {
                return null;
            }

            Object id = ((Map<?, ?>) item).get("id");
            if (id == null) {
                return null;
            }

            String modelId = String.valueOf(id);
            return StringUtils.isBlank(modelId) ? null : modelId;
        });
    }

    /**
     * 执行 OpenAI 兼容接口请求
     *
     * 地址非法、网络异常时记录原因。
     *
     * @param method 请求方法
     * @param url 请求地址
     * @param apiKey API 密钥
     * @param headers 请求 Header
     * @param body JSON 请求体，可为空
     * @return 请求结果
     */
    private static HttpOutcome executeRequest(String method, String url,
                                              String apiKey,
                                              Map<String, String> headers,
                                              String body) {
        try {
            HttpRequest request = buildOpenAiRequest(
                    method, url, apiKey, headers, body);

            HttpResponse<String> response = HTTP_CLIENT.send(
                    request,
                    HttpResponse.BodyHandlers.ofString()
            );

            return new HttpOutcome(
                    response.statusCode(),
                    null,
                    response.body()
            );

        } catch (InterruptedException e) {
            // 保留线程中断状态
            Thread.currentThread().interrupt();

            return new HttpOutcome(0,
                    "请求被中断，请检查服务状态（InterruptedException）",
                    null);

        } catch (Exception e) {
            // HTTP 客户端异常可能包含密钥或 Header 原文，不能直接回传。
            return new HttpOutcome(0,
                    "请求发送失败，请检查服务地址、密钥及 Header（"
                            + e.getClass().getSimpleName() + "）",
                    null);
        }
    }

    /**
     * 构建 OpenAI 兼容接口的 HTTP 请求
     *
     * 携带 API 密钥与静态 Header，包含 ${session} 占位符的 Header 跳过。
     *
     * @param method 请求方法
     * @param url 请求地址
     * @param apiKey API 密钥
     * @param headers 请求 Header
     * @param body JSON 请求体
     * @return HTTP 请求
     */
    private static HttpRequest buildOpenAiRequest(String method, String url,
                                                  String apiKey,
                                                  Map<String, String> headers,
                                                  String body) {
        HttpRequest.Builder builder = HttpRequest.newBuilder()
                .uri(URI.create(url))
                .timeout(Duration.ofMillis(READ_TIMEOUT))
                .header(HEADER_ACCEPT, CONTENT_TYPE_JSON);

        if (StringUtils.isNotBlank(apiKey)) {
            builder.setHeader("Authorization", "Bearer " + apiKey);
        }

        if (headers != null && !headers.isEmpty()) {
            for (Map.Entry<String, String> header : headers.entrySet()) {
                String key = header.getKey();
                String value = header.getValue();

                if (StringUtils.isBlank(key)
                        || StringUtils.contains(value,
                        Ai1LlmModelFactory.SESSION_PLACEHOLDER)) {
                    continue;
                }

                // 使用 setHeader，避免同名 Header 重复添加
                builder.setHeader(
                        key.trim(),
                        StringUtils.defaultString(value)
                );
            }
        }

        if (body != null) {
            builder.header(HEADER_CONTENT_TYPE, CONTENT_TYPE_JSON);
            builder.method(method,
                    HttpRequest.BodyPublishers.ofString(body));
        } else {
            builder.method(method,
                    HttpRequest.BodyPublishers.noBody());
        }

        return builder.build();
    }

    /**
     * 认证失败：HTTP 401 未授权、403 禁止访问
     */
    private static boolean isAuthFail(int httpCode) {
        return httpCode == HTTP_UNAUTHORIZED
                || httpCode == HTTP_FORBIDDEN;
    }

    /**
     * 构建连通测试结果
     */
    private static Ai1ProviderConnectRespVO buildConnectResult(
            boolean connectable, int httpCode, String message,
            long startTime) {
        return new Ai1ProviderConnectRespVO()
                .setConnectable(connectable)
                .setHttpCode(httpCode)
                .setMessage(message)
                .setElapsedMs(System.currentTimeMillis() - startTime);
    }

    /**
     * HTTP 请求结果
     */
    @Data
    @AllArgsConstructor
    private static class HttpOutcome {

        /**
         * HTTP 状态码，0 表示网络异常未收到响应
         */
        private int httpCode;

        /**
         * 异常信息
         */
        private String message;

        /**
         * 响应体
         */
        private String body;
    }

}
