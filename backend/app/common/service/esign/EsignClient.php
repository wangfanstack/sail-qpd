<?php

namespace app\common\service\esign;

use support\Log;
use support\Redis;

/**
 * e签宝 V3 底层 HTTP 客户端：请求签名 + Content-MD5 + 统一错误处理 + 签名口径自动探测
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §12.1 / §12.2
 *
 * ============================ 签名口径说明（重要） ============================
 *
 * `X-Tsign-Open-Ca-Signature = Base64(HMAC-SHA256(StringToSign, AppSecret))`，
 * StringToSign 为 **6 行**，用 `\n` 连接（其中第 5 行 Date 部分留空但**换行符保留**）：
 *
 * ```
 * 行1  HTTPMethod            大写，如 GET / POST
 * 行2  Accept                固定值（星号-斜杠-星号，见下方请求头）
 * 行3  Content-MD5           GET/DELETE **必须为空串**；POST 为 base64(md5(rawBody, true))
 * 行4  Content-Type          GET/DELETE **必须为空串**；POST 与请求头逐字符一致
 * 行5  (空行)                —— 对应官方模板里的 Date，留空
 * 行6  CanonicalizedResource 路径（不含 scheme://host），GET 时是否带 query 见变体表
 * ```
 *
 * ⚠️ **踩坑记录**：GET 请求若按「空 body 的 MD5 base64（`1B2M2Y8AsgTpgAmY7PhCfg==`）」
 *    填第 3 行，会稳定返回 `401 INVALID_SIGNATURE` —— 官方文档明确「GET 和 DELETE
 *    且 Body 无数据时此参数可为 "" 或不传」。这正是本项目首次联调遇到的报错。
 *
 * ⚠️ 关于「第 5 行是时间戳还是空行」「资源串是否含 query」「x-tsign-open-* 是否入签」，
 *    不同文档/示例存在分歧（CSDN 实测稿为「空行 + 不含 query + 不入签」）。
 *    本类因此实现**签名变体自动探测**：默认用 V0（实测口径），若返回
 *    `INVALID_SIGNATURE` 且当前请求是 **GET（幂等）**，则自动换下一个变体重试，
 *    命中后写入 Redis 缓存并打日志，后续请求（含 POST）直接使用命中变体。
 *    探测**只在 GET 上做**，避免对 `create-by-sign-template` 这类非幂等接口重复调用。
 *
 * 官方提供签名计算测试工具可用于对拍：https://open.esign.cn/tools/signature
 * `php webman esign:ping --signature` 会打印待签串（换行可见）与签名值。
 *
 * ⚠️ **参数排序（实测踩坑）**：e签宝按**自身顺序规范化** query 后计算签名。
 *    若实发 URL 的参数顺序与签名串不一致（例如 `signTemplateId` 在 `orgId` 之前），
 *    会得到 `401 INVALID_SIGNATURE`；同样的参数**排序后**（`orgId` 在前）即成功。
 *    本类的 `buildQueryString()` 已统一 `ksort()`，URL 与签名串共用同一份编码结果。
 *
 * ⚠️ **企业授权主体 orgId（实测踩坑）**：企业维度接口（模板详情、创建签署流程等）
 *    必须携带 orgId，否则返回 `code=1451047 校验认证授权失败: 请求参数错误: 授权主体oid不能为空`。
 *    经实测，传递方式是**业务参数**而非请求头：
 *      - `GET/DELETE` → **query 参数** `orgId`（已验证 `/v3/sign-templates/detail` 返回 code=0）
 *      - `POST`       → **请求体字段** `orgId`（已验证 `create-by-sign-template` 通过 oid 校验）
 *    实测无效的写法：`X-Tsign-Open-Org-Id` / `X-Tsign-Open-OrgId` / `X-Tsign-Open-Org-ID` /
 *    `X-Tsign-Open-Project-Id` / `X-Tsign-Open-Oid` 五种请求头写法**结果完全一致（均报 oid 为空）**。
 *    ⚠️ POST 接口的业务参数（如 `signTemplateId`）也**必须在 body 内**，放 query 会被视为未传。
 *
 * ============================ 其它约束 ============================
 *
 *  1. **不要使用同步 sleep 轮询**——「去阻塞」要求指禁止在上层业务里 sleep 等待
 *     链接就绪，本类只做单次请求（外加一次签名变体探测）。
 *  2. 本类**不打印请求/响应体**（可能含身份证号等敏感信息），仅打印错误摘要。
 * ==========================================================================
 */
class EsignClient
{
    /** 空 Body 的 MD5 base64（仅用于日志/调试对照，GET 签名中**不得**使用） */
    public const EMPTY_BODY_MD5_B64 = '1B2M2Y8AsgTpgAmY7PhCfg==';

    /** 企业授权主体参数名（**业务参数**：GET 放 query、POST 放 body；不是请求头） */
    public const ORG_ID_PARAM = 'orgId';

    /** 签名变体缓存键（记录探测命中的变体索引） */
    private const CACHE_KEY_VARIANT = 'esign:sign_variant';

    /** 进程内变体缓存（Redis 不可用时的兜底） */
    private static ?int $variantInMemory = null;

    /**
     * 签名变体表（按可能性排序，索引 0 为默认优先）
     *
     * - `get_md5`：GET/DELETE 时第 3 行的取值；`empty`=空串（实测口径）｜`b64empty`=空 body 的 MD5 base64
     * - `get_ct` ：GET/DELETE 时第 4 行取值；`empty`=空串
     * - `line5`  ：第 5 行；`blank`=空行（实测口径）｜`ts`=毫秒时间戳
     * - `query`  ：资源串是否附带 query（`true`=带）
     * - `canon_headers`：是否把 `x-tsign-open-*` 头按字典序拼入（实测口径为 `false`）
     */
    private const SIGN_VARIANTS = [
        ['get_md5' => 'empty',    'get_ct' => 'empty', 'line5' => 'blank', 'query' => true,  'canon_headers' => false],
        ['get_md5' => 'empty',    'get_ct' => 'empty', 'line5' => 'blank', 'query' => false, 'canon_headers' => false],
        ['get_md5' => 'empty',    'get_ct' => 'empty', 'line5' => 'ts',    'query' => true,  'canon_headers' => false],
        ['get_md5' => 'b64empty', 'get_ct' => 'empty', 'line5' => 'blank', 'query' => true,  'canon_headers' => false],
        ['get_md5' => 'empty',    'get_ct' => 'empty', 'line5' => 'blank', 'query' => true,  'canon_headers' => true],
    ];

    // ===================== 环境与配置 =====================

    /** 当前环境 sandbox/prod */
    public static function env(): string
    {
        $env = (string)config('esign.env', 'sandbox');
        return in_array($env, ['sandbox', 'prod'], true) ? $env : 'sandbox';
    }

    /** 当前环境的配置块 */
    public static function envConfig(): array
    {
        $env = self::env();
        $conf = (array)config('esign.envs.' . $env, []);
        return [
            'host'        => rtrim((string)($conf['host'] ?? ''), '/'),
            'app_id'      => (string)($conf['app_id'] ?? ''),
            'app_secret'  => (string)($conf['app_secret'] ?? ''),
            'org_id'      => (string)($conf['org_id'] ?? ''),
            'template_id' => (string)($conf['template_id'] ?? ''),
        ];
    }

    public static function templateId(): string
    {
        return (string)(self::envConfig()['template_id'] ?? '');
    }

    public static function orgId(): string
    {
        return (string)(self::envConfig()['org_id'] ?? '');
    }

    public static function templateVersion(): string
    {
        return (string)config('esign.template_version', '');
    }

    /** 回调来源 IP 白名单（按当前环境自动取；空数组 = 跳过 IP 校验，仅联调期使用） */
    public static function notifyIpWhitelist(): array
    {
        $list = (array)config('esign.notify_ip_whitelist.' . self::env(), []);
        return array_values(array_filter(array_map('strval', $list)));
    }

    /** 沙箱测试账号 uid 白名单 */
    public static function sandboxTestUids(): array
    {
        return array_values(array_filter(array_map('intval', (array)config('esign.sandbox_test_uids', []))));
    }

    /**
     * 沙箱是否放行**全部用户**（`ESIGN_SANDBOX_ALLOW_ALL`）
     *
     * 仅 `env=sandbox` 生效；`env=prod` 恒为 `false`（生产本就全量放行，
     * 此项在 prod 无意义，返回 false 可避免调用方误判"在生产开了测试开关"）。
     */
    public static function sandboxAllowAll(): bool
    {
        if (self::env() !== 'sandbox') {
            return false;
        }
        return (bool)config('esign.sandbox_allow_all', false);
    }

    /**
     * 该 uid 是否允许**写入业务表**（`user_distributor` / `users.identity` / `document_read_log`）
     *
     * | 环境 | uid | 是否写入业务表 |
     * |---|---|---|
     * | `prod` | 任意 | ✅ 写入（正常生产链路） |
     * | `sandbox` | **放行全部**（`ESIGN_SANDBOX_ALLOW_ALL=true`） | ✅ 写入（测试实例等价生产行为） |
     * | `sandbox` | **在白名单** | ✅ 写入（用于验证完整链路） |
     * | `sandbox` | 不在白名单且未放行全部 | ❌ 跳过（防污染真实用户数据） |
     *
     * ⚠️ **设计演进说明（§11.2 修订）**：原实现为「`env=sandbox` 时一律不写业务表」，
     * 后果是**沙箱无法验证任何业务落地** —— 而 §27 验收用例中的「0 元用户签署后
     * `status` 保持 1 且 `zero_signed=1`」「状态推进到待培训」「重签标记」等
     * **只能等到生产才能验证**，测试覆盖存在真实盲区（本次联调即因此无法闭环）。
     *
     * 改为按「沙箱 + 白名单 uid」放行后：
     *  - 非白名单 uid 仍被完全隔离，不会误伤真实用户；
     *  - 白名单测试账号可走**完整链路**（含业务落库、状态推进、门禁生效）。
     *
     * 再追加「沙箱放行全部用户」（`ESIGN_SANDBOX_ALLOW_ALL`）以支持
     * **用任意真实账号在测试实例上走完整流程**（详见 config/esign.php 的风险说明）。
     */
    public static function shouldWriteBusiness(int $uid): bool
    {
        if (self::env() === 'prod') {
            return true;
        }
        if (self::sandboxAllowAll()) {
            self::auditLog('[esign] 沙箱已开启「放行全部用户」，写入业务表 uid=' . $uid
                . '（真实写入，仅限测试实例；若与生产共用库请立即关闭 ESIGN_SANDBOX_ALLOW_ALL）');
            return true;
        }
        if (!in_array($uid, self::sandboxTestUids(), true)) {
            return false;
        }
        // 沙箱下写了业务表，留痕便于审计（每个流程仅一条）
        self::auditLog('[esign] 沙箱环境按白名单写入业务表 uid=' . $uid
            . '（仅测试账号；生产不受影响）');
        return true;
    }

    /**
     * 审计日志（**失败绝不影响放行判定**）
     *
     * ⚠️ 实测教训：`Log::warning()` 在日志配置缺失的环境（纯 CLI / 单测 / 日志组件异常）
     * 会抛 `TypeError: Log::handlers(): Argument #1 ($config) must be of type array, null given`。
     * 而本方法被 `shouldWriteBusiness()` 调用 —— 那是**安全闸门**：
     * 若日志异常向上冒泡，在 `markSigned()` 里会连带**业务落地失败**，
     * 在 `createSignFlow()` 里会让用户无法发起签署。
     * **审计日志永远不能拖垮它要审计的流程**，故此处吞掉日志异常。
     */
    private static function auditLog(string $message): void
    {
        try {
            Log::warning($message);
        } catch (\Throwable $e) {
            // 有意吞掉：留痕失败不应改变业务结果
        }
    }

    public static function cutoverTime(): int
    {
        return (int)config('esign.cutover_time', 0);
    }

    /**
     * 环境安全自检（启动 / 首次调用时执行）
     *
     * @throws \RuntimeException 配置与环境不匹配、或必填项缺失
     */
    public static function assertEnvSafe(): void
    {
        $env = self::env();
        $conf = self::envConfig();

        if ($conf['host'] === '') {
            throw new \RuntimeException('e签宝 host 未配置（ESIGN_' . strtoupper($env) . '_HOST）');
        }
        if ($conf['app_id'] === '' || $conf['app_secret'] === '') {
            throw new \RuntimeException('e签宝 app_id / app_secret 未配置（环境：' . $env . '）');
        }
        if ($conf['template_id'] === '') {
            throw new \RuntimeException('e签宝分销协议模板 ID 未配置（环境：' . $env . '）');
        }
        // 企业授权主体：模板详情 / 创建签署流程等企业维度接口必填，
        // 缺失时 e签宝只回「授权主体oid不能为空」(1451047)，故在此前置校验以便快速定位
        if ($conf['org_id'] === '') {
            throw new \RuntimeException('e签宝企业主体 ID（orgId）未配置（ESIGN_' . strtoupper($env)
                . '_ORG_ID）。该值以业务参数 orgId 下发（GET→query / POST→body），企业维度接口必填');
        }

        // 生产环境 host 不得含 sml（沙箱标识）
        if ($env === 'prod' && stripos($conf['host'], 'sml') !== false) {
            throw new \RuntimeException('环境配置冲突：ESIGN_ENV=prod 但 host 为沙箱地址 ' . $conf['host']);
        }
        // 沙箱环境必须**显式声明**用户放行范围，避免"没配就等于全放"的隐性风险：
        // 二者必须有其一 —— ① 非空白名单；② 显式开启"放行全部用户"。
        if ($env === 'sandbox' && empty(self::sandboxTestUids()) && !self::sandboxAllowAll()) {
            throw new \RuntimeException(
                '沙箱环境必须二选一：配置 ESIGN_SANDBOX_TEST_UIDS（测试账号 uid 白名单），'
                . '或显式开启 ESIGN_SANDBOX_ALLOW_ALL=true（放行全部用户，仅限测试实例）'
            );
        }
        // 回调地址必须是公网可访问的绝对 URL
        $notifyUrl = (string)config('esign.notify_url', '');
        if (stripos($notifyUrl, 'http') !== 0) {
            throw new \RuntimeException('ESIGN_NOTIFY_URL 必须配置为完整绝对地址（如 https://api.example.com/api/esign/notify）');
        }
    }

    // ===================== 请求 =====================

    /**
     * 发送请求
     *
     * @param string     $method  HTTP 方法（GET/POST）
     * @param string     $path    相对路径，如 `/v3/sign-templates/detail`（**不含 host**）
     * @param array      $query   query 参数
     * @param array|null $body    JSON 请求体（GET 传 null）
     * @param bool       $withOrg 是否自动附带企业授权主体 orgId（默认是；
     *                            少数不需企业上下文的接口可传 false）
     * @return array{code:int,message:string,data:array,raw:string,http_status:int,variant:int}
     * @throws \RuntimeException 网络异常或响应无法解析
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, bool $withOrg = true): array
    {
        $method = strtoupper($method);
        self::assertEnvSafe();

        $variant = $this->currentVariant();
        $result = $this->sendOnce($method, $path, $query, $body, $variant, $withOrg);

        // 签名口径不符时，仅在幂等的 GET 上自动探测其它变体（避免重复创建签署流程）
        if ($this->isSignatureError($result) && $method === 'GET') {
            foreach (array_keys(self::SIGN_VARIANTS) as $candidate) {
                if ($candidate === $variant) {
                    continue;
                }
                $probe = $this->sendOnce($method, $path, $query, $body, $candidate, $withOrg);
                if (!$this->isSignatureError($probe)) {
                    $this->rememberVariant($candidate);
                    Log::warning('[esign] 签名口径已自动探测命中：variant=' . $candidate
                        . '（原 variant=' . $variant . '），已缓存至 ' . self::CACHE_KEY_VARIANT);
                    return $probe;
                }
            }
            Log::error('[esign] 所有签名变体均返回签名错误，请用官方工具对拍：'
                . 'https://open.esign.cn/tools/signature（可执行 php webman esign:ping --signature 打印待签串）');
        }

        return $result;
    }

    /**
     * 用指定签名变体发送一次请求并解析响应
     *
     * @return array{code:int,message:string,data:array,raw:string,http_status:int,variant:int,error:string}
     */
    private function sendOnce(string $method, string $path, array $query, ?array $body, int $variant, bool $withOrg = true): array
    {
        $conf = self::envConfig();
        $isGet = in_array($method, ['GET', 'DELETE'], true);

        // 企业授权主体（orgId）：以**业务参数**传递，不是请求头（实测见类注释）。
        // GET/DELETE → query；POST → body。缺失时 e签宝返回
        // 「校验认证授权失败: 请求参数错误: 授权主体oid不能为空」(code 1451047)。
        if ($withOrg && $conf['org_id'] !== '') {
            if ($isGet) {
                $query['orgId'] = $conf['org_id'];
            } else {
                $body = is_array($body) ? $body : [];
                $body['orgId'] = $conf['org_id'];
            }
        }

        $rawBody = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE);

        // Content-Type：GET/DELETE 不带（避免 curl 自动补默认值导致签名与实发不一致）
        $contentType = $isGet ? '' : 'application/json';
        $accept = '*/*';
        $contentMd5 = $isGet ? '' : base64_encode(md5($rawBody, true));
        $timestamp = (string)(int)(microtime(true) * 1000);

        // query 串：URL 与签名资源串必须使用**同一份**编码结果（且必须**排序**，
        // 见类注释「参数排序」：e签宝按其自身顺序规范化，倒序会得到 INVALID_SIGNATURE）
        $queryString = self::buildQueryString($query);
        $resourceWithQuery = $path . ($queryString !== '' ? '?' . $queryString : '');

        $stringToSign = $this->buildStringToSign(
            $method,
            $contentMd5,
            $contentType,
            $timestamp,
            $path,
            $resourceWithQuery,
            $variant
        );
        $signature = base64_encode(hash_hmac('sha256', $stringToSign, $conf['app_secret'], true));

        $headers = [
            'Accept: ' . $accept,
            'X-Tsign-Open-App-Id: ' . $conf['app_id'],
            'X-Tsign-Open-Auth-Mode: Signature',
            'X-Tsign-Open-Ca-Timestamp: ' . $timestamp,
            'X-Tsign-Open-Ca-Signature: ' . $signature,
        ];
        if (!$isGet) {
            $headers[] = 'Content-MD5: ' . $contentMd5;
            $headers[] = 'Content-Type: ' . $contentType;
        }

        $url = $conf['host'] . $path . ($queryString !== '' ? '?' . $queryString : '');
        $sent = $this->send($method, $url, $headers, $rawBody);

        if ($sent['status'] === 0) {
            throw new \RuntimeException('e签宝请求失败：' . $sent['error']);
        }

        $decoded = json_decode($sent['body'], true);
        if (!is_array($decoded)) {
            // 不打印响应体（可能含敏感信息），仅给长度与状态码
            throw new \RuntimeException('e签宝响应解析失败（HTTP ' . $sent['status'] . '，body 长度 ' . strlen($sent['body']) . '）');
        }

        $code = (int)($decoded['code'] ?? -1);
        $message = (string)($decoded['message'] ?? '');
        if ($code !== 0) {
            Log::warning('[esign] 接口返回异常 code=' . $code . ' message=' . $message
                . ' path=' . $path . ' http=' . $sent['status'] . ' variant=' . $variant);
        }

        return [
            'code'        => $code,
            'message'     => $message,
            'data'        => (array)($decoded['data'] ?? []),
            'raw'         => $sent['body'],
            'http_status' => $sent['status'],
            'variant'     => $variant,
            'error'       => '',
        ];
    }

    /**
     * 是否为签名类错误（用于触发变体探测）
     */
    private function isSignatureError(array $result): bool
    {
        if ($result['http_status'] === 401) {
            return true;
        }
        if ((int)$result['code'] !== 401) {
            return false;
        }
        $msg = strtoupper((string)$result['message']);
        return str_contains($msg, 'SIGNATURE') || str_contains((string)$result['message'], '签名');
    }

    // ===================== 签名 =====================

    /**
     * 构造待签名字符串（6 行，见类注释）
     *
     * @param int    $variant            签名变体索引（见 SIGN_VARIANTS）
     * @param string $pathOnly           仅路径
     * @param string $resourceWithQuery  路径 + 已编码 query（变体 query=false 时退化为 $pathOnly）
     */
    public function buildStringToSign(
        string $method,
        string $contentMd5,
        string $contentType,
        string $timestamp,
        string $pathOnly,
        string $resourceWithQuery,
        int $variant = 0
    ): string {
        $method = strtoupper($method);
        $isGet = in_array($method, ['GET', 'DELETE'], true);
        $v = self::SIGN_VARIANTS[$variant] ?? self::SIGN_VARIANTS[0];

        // 第 3 行 Content-MD5
        $line3 = $contentMd5;
        if ($isGet) {
            $line3 = $v['get_md5'] === 'b64empty' ? self::EMPTY_BODY_MD5_B64 : '';
        }
        // 第 4 行 Content-Type
        $line4 = ($isGet && $v['get_ct'] === 'empty') ? '' : $contentType;
        // 第 5 行（官方模板的 Date 位；实测口径为留空）
        $line5 = $v['line5'] === 'ts' ? $timestamp : '';
        // 资源串
        $resource = $v['query'] ? $resourceWithQuery : $pathOnly;
        // 可选：x-tsign-open-* 头段（按头名升序；与实发头保持一致）
        // 仅含实际会下发的头：orgId 走业务参数，不属于头段
        $canonicalHeaders = $v['canon_headers'] ? "x-tsign-open-auth-mode:Signature\n" : '';

        return $method . "\n"
            . '*/*' . "\n"
            . $line3 . "\n"
            . $line4 . "\n"
            . $line5 . "\n"
            . $canonicalHeaders
            . $resource;
    }

    /**
     * 生成签名调试信息（供 esign:ping --signature 与官方工具对拍）
     *
     * @return array{0:array} 仅返回默认变体（V0）的待签串与签名，附带全部变体索引
     */
    public function debugSignature(string $method, string $path, array $query = [], ?array $body = null, int $variant = 0): array
    {
        $conf = self::envConfig();
        $method = strtoupper($method);
        $isGet = in_array($method, ['GET', 'DELETE'], true);

        // 与 sendOnce() 保持一致地注入企业主体，保证打印出的待签串就是实发内容
        if ($conf['org_id'] !== '') {
            if ($isGet) {
                $query['orgId'] = $conf['org_id'];
            } else {
                $body = is_array($body) ? $body : [];
                $body['orgId'] = $conf['org_id'];
            }
        }

        $rawBody = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE);
        $contentType = $isGet ? '' : 'application/json';
        $contentMd5 = $isGet ? '' : base64_encode(md5($rawBody, true));
        $timestamp = (string)(int)(microtime(true) * 1000);

        $queryString = self::buildQueryString($query);
        $resourceWithQuery = $path . ($queryString !== '' ? '?' . $queryString : '');

        $stringToSign = $this->buildStringToSign(
            $method,
            $contentMd5,
            $contentType,
            $timestamp,
            $path,
            $resourceWithQuery,
            $variant
        );

        return [
            'variant'         => $variant,
            'variant_count'   => count(self::SIGN_VARIANTS),
            'method'          => $method,
            'path'            => $path,
            'query_string'    => $queryString,
            'content_md5'     => $contentMd5,
            'content_type'    => $contentType,
            'timestamp'       => $timestamp,
            'string_to_sign'  => $stringToSign,
            'string_readable' => str_replace("\n", "\\n\n", $stringToSign),
            'signature'       => base64_encode(hash_hmac('sha256', $stringToSign, $conf['app_secret'], true)),
        ];
    }

    // ===================== 签名变体缓存 =====================

    /** 当前使用的签名变体索引（Redis 优先，进程内兜底） */
    private function currentVariant(): int
    {
        try {
            $cached = Redis::get(self::CACHE_KEY_VARIANT);
            if ($cached !== null && $cached !== false && $cached !== '') {
                $idx = (int)$cached;
                if (isset(self::SIGN_VARIANTS[$idx])) {
                    return $idx;
                }
            }
        } catch (\Throwable $e) {
            // Redis 不可用：退化为进程内缓存
        }
        return self::$variantInMemory ?? 0;
    }

    /** 记住探测命中的变体 */
    private function rememberVariant(int $variant): void
    {
        self::$variantInMemory = $variant;
        try {
            Redis::set(self::CACHE_KEY_VARIANT, (string)$variant);
        } catch (\Throwable $e) {
            // 忽略：进程内缓存已生效，重启后会重新探测
        }
    }

    /** 清除变体缓存（运维用：换环境/怀疑口径变了时重置） */
    public static function resetVariant(): void
    {
        self::$variantInMemory = null;
        try {
            Redis::del(self::CACHE_KEY_VARIANT);
        } catch (\Throwable $e) {
            // 忽略
        }
    }

    // ===================== 内部工具 =====================

    /**
     * 构造 query 串（URL 与签名资源串共用，保证编码完全一致）
     */
    private static function buildQueryString(array $query): string
    {
        if (empty($query)) {
            return '';
        }
        ksort($query);
        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * 执行 HTTP 请求（curl；与工程其它第三方客户端保持一致）
     *
     * @return array{status:int,body:string,error:string}
     */
    private function send(string $method, string $url, array $headers, string $rawBody): array
    {
        $timeout = (int)config('esign.timeout', 10);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => max(3, $timeout),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($method !== 'GET' && $rawBody !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
        }

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || $body === false) {
            return ['status' => 0, 'body' => '', 'error' => $error . '(#' . $errno . ')'];
        }
        return ['status' => $status, 'body' => (string)$body, 'error' => ''];
    }
}
