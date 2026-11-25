<?php
/**
 * e签宝（SaaS API V3）配置 —— 依据 docs/分销协议e签宝接入方案-v3.2.md §11.1
 *
 * 设计要点：
 *  - `env` 是唯一环境开关，参与所有落库与回调校验，避免沙箱数据污染生产；
 *  - `host` / 凭据 / `template_id` **按环境分组**，避免切换时漏改单项导致 host 与凭据错配；
 *  - 启动自检（EsignService::assertEnvSafe()）会校验 env 与 host 的匹配关系。
 *
 * 环境变量清单（.env）：
 *   ESIGN_ENV             = sandbox | prod
 *   ESIGN_SANDBOX_HOST    = https://smlopenapi.esign.cn
 *   ESIGN_SANDBOX_APP_ID / ESIGN_SANDBOX_APP_SECRET / ESIGN_SANDBOX_ORG_ID / ESIGN_SANDBOX_TEMPLATE_ID
 *   ESIGN_PROD_HOST       = https://openapi.esign.cn
 *   ESIGN_PROD_APP_ID / ESIGN_PROD_APP_SECRET / ESIGN_PROD_ORG_ID / ESIGN_PROD_TEMPLATE_ID
 *   ESIGN_SANDBOX_TEST_UIDS = 逗号分隔的沙箱测试账号 uid（白名单；非白名单 uid 拒绝发起且不写业务表）
 *   ESIGN_SANDBOX_ALLOW_ALL = true | false（**沙箱放行全部用户**；默认 false。
 *                             开启后沙箱不校验 uid，签署结果会真实写入业务表，
 *                             仅限「数据库不与生产共用」的测试实例，详见下方 'sandbox_allow_all' 注释）
 *   ESIGN_TEST_SIGNER_ACCOUNT / _NAME / _CARD_NO = 联调测试签署身份（仅 esign:sign-demo 使用）
 *   ESIGN_TRANSACTOR_ACCOUNT = 机构经办人账号（手机号或邮箱）—— **机构参与方必填**
 *   CRYPTO_KEY            见 config/crypto.php
 */
return [
    // 当前运行环境：sandbox / prod（唯一环境开关）
    'env' => env('ESIGN_ENV', 'sandbox'),

    // 环境分组配置
    'envs' => [
        'sandbox' => [
            'host'        => env('ESIGN_SANDBOX_HOST', 'https://smlopenapi.esign.cn'),
            'app_id'      => env('ESIGN_SANDBOX_APP_ID', ''),
            'app_secret'  => env('ESIGN_SANDBOX_APP_SECRET', ''),
            'org_id'      => env('ESIGN_SANDBOX_ORG_ID', ''),
            'template_id' => env('ESIGN_SANDBOX_TEMPLATE_ID', ''),
        ],
        'prod' => [
            'host'        => env('ESIGN_PROD_HOST', 'https://openapi.esign.cn'),
            'app_id'      => env('ESIGN_PROD_APP_ID', ''),
            'app_secret'  => env('ESIGN_PROD_APP_SECRET', ''),
            'org_id'      => env('ESIGN_PROD_ORG_ID', ''),
            'template_id' => env('ESIGN_PROD_TEMPLATE_ID', ''),
        ],
    ],

    // 协议版本号（写入 esign_sign_flow.template_version，便于追溯）
    'template_version' => env('ESIGN_TEMPLATE_VERSION', ''),

    // 回调与回跳
    'notify_url'   => env('ESIGN_NOTIFY_URL', '/api/esign/notify'),
    'redirect_url' => env('ESIGN_REDIRECT_URL', ''),

    // HTTP 超时（秒）
    'timeout' => (int)env('ESIGN_TIMEOUT', 10),

    // 模板详情缓存 TTL（秒）
    'template_cache_ttl' => (int)env('ESIGN_TEMPLATE_CACHE_TTL', 600),

    // 回调来源 IP 白名单（按 env 自动取）
    //
    // ⚠️ 联调注意：e签宝回调的来源 IP 必须**端到端可见**才能命中白名单。
    //    下列情况会导致取到的 IP 不是 e签宝的 IP，从而一律 403：
    //      - 本地开发经内网穿透（frp / ngrok / natapp）暴露，隧道通常不透传真实来源 IP；
    //      - 前置 CDN / WAF 未透传 X-Forwarded-For。
    //    本地或临时环境联调时，把对应环境的变量**留空**即可跳过 IP 校验
    //    （`verifyNotify` 在列表为空时只校验签名，且每次会写告警日志）。
    //    **生产必须保持官方 IP，不得留空。**
    //
    // 官方 IP：正式 118.31.35.8 / 测试 47.96.79.204
    'notify_ip_whitelist' => [
        'prod' => array_values(array_filter(array_map('trim', explode(
            ',',
            // ⚠️ 默认值必须是**官方 IP**：它是生产的最后一道兜底。
            //    本地/隧道联调要跳过校验时，请在 .env 里把变量**留空**
            //    （ESIGN_NOTIFY_IP_WHITELIST_SANDBOX=），**不要改这里的默认值** ——
            //    改默认值会让生产环境也一并跳过来源 IP 校验（安全降级）。
            (string)env('ESIGN_NOTIFY_IP_WHITELIST_PROD', '118.31.35.8')
        )))),
        'sandbox' => array_values(array_filter(array_map('trim', explode(
            ',',
            (string)env('ESIGN_NOTIFY_IP_WHITELIST_SANDBOX', '47.96.79.204')
        )))),
    ],

    // 沙箱测试账号 uid 白名单
    //
    // 非白名单 uid 在沙箱环境下：① 拒绝发起签署；② 不写任何业务表（防误伤真实用户）。
    // 与下一项 `sandbox_allow_all` 二选一即可；开启 allow_all 时本项可为空。
    'sandbox_test_uids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string)env('ESIGN_SANDBOX_TEST_UIDS', ''))
    ))),

    // 🔴 **沙箱放行全部用户**（`ESIGN_SANDBOX_ALLOW_ALL`，默认 false）
    //
    // =true 时，沙箱环境下**不校验 uid**：任何用户都可发起签署，且签署结果会
    // **正常写入业务表**（`user_distributor` 状态机、`users.true_name/card_no`、
    // 门禁与奖励链路）—— 即「测试环境完全等价于生产的功能行为，只是走沙箱通道」。
    //
    // ⚠️ 开启前必须确认（**这是数据安全问题，不是开关问题**）：
    //    ① 该实例的数据库**不是**生产库，或
    //    ② 你能接受这些真实账号的 `user_distributor` / `users` 行被沙箱流程改写。
    //    沙箱签署是**真实写入**，只是 e签宝侧走沙箱通道 —— 若站点数据与生产共用，
    //    真实用户的实名信息与分销状态会被测试流程污染，且**不可区分来源**。
    //
    // 仅对 `env=sandbox` 生效；`env=prod` 时本项**无任何作用**（生产本就是全量放行）。
    // 开启后每次写入业务表都会打 `Log::warning` 留痕，便于事后审计。
    'sandbox_allow_all' => filter_var(env('ESIGN_SANDBOX_ALLOW_ALL', 'false'), FILTER_VALIDATE_BOOLEAN),

    // 联调用的测试签署身份 —— **仅供 `php webman esign:sign-demo` 使用，不参与任何业务逻辑**
    //
    // 沙箱实名需与 e签宝沙箱测试身份一致，否则创建流程会失败。
    // 也可通过命令行 `--account=` / `--name=` / `--card-no=` 临时传入（推荐，不落盘）。
    'test_signer' => [
        'account' => env('ESIGN_TEST_SIGNER_ACCOUNT', ''),  // 手机号或邮箱
        'name'    => env('ESIGN_TEST_SIGNER_NAME', ''),
        'card_no' => env('ESIGN_TEST_SIGNER_CARD_NO', ''),
    ],

    // 机构经办人账号（手机号或邮箱）—— **机构参与方必填**
    //
    // 模板参与方设为「发起人本人」时，创建流程必须指定发起方经办人，否则报
    // 「参数错误: 企业参与方经办人不能为空」。
    // 该账号须为**已在 e签宝注册**的账号：系统会调用
    // `GET /v3/persons/identity-info` 换取经办人账号ID（transactorPsnId，缓存 30 天）。
    //
    // ⚠️ 合法配对（实测，二选一，不可混用）：
    //    orgId + transactor{transactorPsnId}                          ← 本项目采用
    //    orgName + transactor{transactorPsnAccount, transactorName}
    'transactor_account' => env('ESIGN_TRANSACTOR_ACCOUNT', ''),

    // 上线时间点（Unix 秒）。标记重签脚本仅处理 sign_time < cutover 的用户，
    // 与「不存在 e签宝完成记录」条件互为兜底；冲突时以实际签署方式为准。
    'cutover_time' => (int)env('ESIGN_CUTOVER_TIME', 0),
];
