<?php
/**
 * IM（HiChat）配置
 */

return [
    // HiChat 商户同步用户（无感登录）配置
    'hichat' => [
        // 商户应用 ID
        'app_id'         => env('HICHAT_APP_ID', ''),
        // 商户应用密钥（用于 HMAC-SHA256 签名，切勿外泄）
        'app_secret'     => env('HICHAT_APP_SECRET', ''),
        // HiChat 服务地址，结尾不要带斜杠
        'base_url'       => env('HICHAT_BASE_URL', ''),
        // 商户同步用户（无感登录）接口路径
        'sync_user_path' => '/api/merchant/sync-user',
        // 商户用户资料变更实时同步接口路径
        'sync_user_profile_path' => '/api/merchant/sync-user-profile',
        // 签名算法，当前固定 HMAC-SHA256
        'sign_algo'      => 'sha256',
        // 是否校验 SSL 证书（生产环境务必设为 true）
        'verify_ssl'     => (bool) env('HICHAT_VERIFY_SSL', false),
        // 请求超时（秒）
        'timeout'        => 10,
        // 瞬时错误（30001/30003）自动重试次数
        'retry_count'    => 1,
        // 重试间隔（微秒）
        'retry_delay_us' => 500000,
    ],
];
