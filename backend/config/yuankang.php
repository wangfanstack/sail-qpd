<?php
/**
 * 圆康 AI（合作伙伴登录）配置
 *
 * 对接说明（《圆康商城接入圆康 AI》）：
 *   1) 商城用户已登录的前提下，由商城**服务端**以 HTTP Basic(client_id:client_secret)
 *      调用 partner_login_path，换取一次性登录码 login_code（有效期约 90 秒）；
 *   2) 前端用 embed_path 拼出圆康授权页（?client_id=xx&login_code=yy），
 *      用户在页面点一次「允许」即进入，无需输入圆康账号密码。
 *
 * 安全：client_secret 只允许存放在服务端 .env，严禁下发前端、严禁写入日志。
 */

return [
    // 圆康分配的客户端 ID（由圆康提供，仅放服务端）
    'client_id' => env('YUANKANG_CLIENT_ID', ''),

    // 圆康分配的客户端密钥（由圆康提供，仅放服务端，严禁外泄）
    'client_secret' => env('YUANKANG_CLIENT_SECRET', ''),

    // 圆康环境地址（无测试沙箱，默认即正式环境；结尾不要带斜杠）
    'base_url' => env('YUANKANG_BASE_URL', 'https://ai.caishen88.ai'),

    // 服务端「换取一次性登录码」接口路径
    'partner_login_path' => '/api/v1/oauth/partner-logins',

    // 圆康授权（embed）页面路径
    'embed_path' => '/embed',

    // 是否校验 SSL 证书（正式环境务必为 true）
    'verify_ssl' => (bool) env('YUANKANG_VERIFY_SSL', true),

    // 请求超时（秒）
    'timeout' => (int) env('YUANKANG_TIMEOUT', 10),

    // displayName 最大长度（圆康限制 80 个字符，超长需截断）
    'display_name_max_length' => 80,

    // externalUserId 字符集与长度约束（圆康限制：长度 1-128，仅 A-Za-z0-9_.:@+=/-）
    'external_user_id_pattern' => '/^[A-Za-z0-9_.:@+=\/-]{1,128}$/',
];
