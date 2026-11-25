<?php
/**
 * 支付系统配置文件
 * 
 * 设计说明：
 * 1. 只保留平台选择配置，去掉开关功能（开关由支付方式的status字段控制）
 * 2. 支付方式编号与平台映射通过数据库sys_config表配置
 * 3. 支持的支付方式：100微信/101支付宝/106微信扫码/107支付宝扫码
 * 4. 支持的平台：wechatPay/alipayPay/sandPay/jainPay
 */

return [
    // 支付业务处理类 根据支付方式表：type字段定义
    'handle' => [
        'shop'   => \app\common\pay\business\ShopBusiness::class,
        'course' => \app\common\pay\business\CourseBusiness::class,
    ],
    // 流水类型 根据实际流水类型修改,接入支付时补上
    'type' => [
        'shop'   => 'orderPay',
        'course' => 'courseOrderPay',
    ],
    'area_table' => [
        'shop'   => 'mall_order',
        'course' => 'course_order',
    ],
    // 退款流水全局id
    'refundTransactionId' => 'orderRefund',

    // ============================================
    // 主动查单兜底（异步通知未到达/超时时，定时 + 前台触发主动查询支付结果）
    // 入口：PayQuerySyncService（定时任务 code=pay_query_sync / php webman pay:query-sync / /api/pay/status）
    // ============================================
    'query_sync' => [
        // 需要兜底的通道（pay_record.channel）。支付宝驱动的查单接口不会落地业务，必须兜底；
        // 微信（V2/V3）与汇付的 sync() 自带落地逻辑，纳入本列表亦安全（幂等）
        'channels'     => ['alipayPay'],
        // 支付发起后至少等待多少秒才允许首次查单（用户可能还在收银台，避免无意义查询）
        'min_age'      => 25,
        // 订单有效期（sysConfig shop.cancel_time）之外再兜底查询的宽限秒数
        'grace'        => 300,
        // 单条记录最多查询次数（超过后交由「待支付记录超时关闭」任务收尾）
        'max_attempts' => 20,
        // 退避表（秒）：第 N 次查询后的等待间隔，超出表长后固定取最后一项
        'backoff'      => [10, 20, 30, 60, 120, 300],
        // 单轮扫描的最大记录数（防止极端堆积时单轮耗时过长）
        'batch'        => 50,
    ],

    // ============================================
    // 支付渠道配置
    // 说明：配置键名对应sys_config表的group字段
    // ============================================
    
    // 微信支付配置（当channel=wechatPay时使用）
    /*'wechatPay' => [
        'appid' => env('WECHAT_APPID', ''),
        'mch_id' => env('WECHAT_MCH_ID', ''),
        'key' => env('WECHAT_KEY', ''),
        'app_secret' => env('WECHAT_APP_SECRET', ''),
        'notify_url' => '/api/pay/notify/wechat',
    ],
    
    // 支付宝配置（当channel=alipayPay时使用）
    'alipayPay' => [
        'app_id' => env('ALIPAY_APP_ID', ''),
        'private_key' => env('ALIPAY_PRIVATE_KEY', ''),
        'public_key' => env('ALIPAY_PUBLIC_KEY', ''),
        'alipay_public_key' => env('ALIPAY_ALIPAY_PUBLIC_KEY', ''),
        'notify_url' => '/api/pay/notify/alipay',
        'return_url' => '/api/pay/return/alipay',
    ],
    
    // 杉德支付配置（当channel=sandPay时使用）
    'sandPay' => [
        'merchant_no' => env('SANDPAY_MERCHANT_NO', ''),
        'md5_key' => env('SANDPAY_MD5_KEY', ''),
        'gateway' => env('SANDPAY_GATEWAY', 'https://cashier.sandpay.com.cn/'),
        'notify_url' => '/api/pay/notify/sandpay',
        'return_url' => '/api/pay/return/sandpay',
    ],
    
    // Joinpay聚合支付配置（当channel=jainPay时使用）
    'jainPay' => [
        'merchant_no' => env('JOINPAY_MERCHANT_NO', '888100000002340'),
        'key_md5' => env('JOINPAY_KEY_MD5', 'da08809cfb899d6dbf5f592256ced24a'),
        'gateway' => 'https://www.joinpay.com/trade/',
        'notify_url' => '/api/pay/notify/joinpay',
        'return_url' => '/api/pay/return/joinpay',
        'sign_type' => env('JOINPAY_SIGN_TYPE', '1'),
    ],
    
    // 汇付（斗拱）支付配置（当channel=huifu时使用）
    // 说明：运行时配置以系统配置组 huifu（system_parameter，字段前缀 huifu_）为准，
    //       此处仅作为独立使用/兜底参考；字段名与剥离前缀后的驱动配置键一致。
    'huifu' => [
        'sysId' => env('HUIFU_SYS_ID', ''),
        'productId' => env('HUIFU_PRODUCT_ID', ''),
        'huifuId' => env('HUIFU_ID', ''),
        'merchantPrivateKey' => env('HUIFU_MERCHANT_PRIVATE_KEY', ''),
        'publicKey' => env('HUIFU_PUBLIC_KEY', ''),
        'gateway' => env('HUIFU_GATEWAY', 'https://api.huifu.com'),
        'notifyUrl' => '/api/pay/notify/huifu',
        'returnUrl' => '/api/pay/return/huifu',
        'wxSubAppid' => env('HUIFU_WX_SUB_APPID', ''),
        'wxAppSubAppid' => env('HUIFU_WX_APP_SUB_APPID', ''),
        'alipayAppid' => env('HUIFU_ALIPAY_APPID', ''),
        // 服务商要求：交易走自有渠道时需上送 channel_no，且必须配合 pay_scene（留空则不上送，取汇付默认配置）
        'wechatChannelNo' => env('HUIFU_WECHAT_CHANNEL_NO', ''),
        'wechatPayScene' => env('HUIFU_WECHAT_PAY_SCENE', ''),
        'alipayChannelNo' => env('HUIFU_ALIPAY_CHANNEL_NO', ''),
        'alipayPayScene' => env('HUIFU_ALIPAY_PAY_SCENE', ''),
        'signType' => 'RSA',
        'checkResponseSign' => env('HUIFU_CHECK_RESPONSE_SIGN', '1'),
    ],

    // 汇付收银台（统一收银台/托管支付）配置（当 pay_wechat_channel=huifuCashier 时使用）
    // 说明：凭证与渠道参数留空时自动继承上面的 huifu 配置（配置共用）；
    //       此处主要填写收银台专属参数。运行时以系统配置组 huifuCashier 为准。
    'huifuCashier' => [
        'preOrderType' => env('HUIFU_CASHIER_PRE_ORDER_TYPE', '3'), // 3 = 微信小程序预下单
        'hostingData' => env('HUIFU_CASHIER_HOSTING_DATA', ''),     // JSON：project_id/callback_url/request_type 等
        // 小程序扩展参数（pre_order_type=3 必传）：JSON，如 {"need_scheme":"Y","seq_id":"APP_xxx"}
        // need_scheme=Y 表示由 App/H5/外部网页 拉起汇付小程序；private_info 留空自动回填支付流水号
        'miniappData' => env('HUIFU_CASHIER_MINIAPP_DATA', ''),
        'notifyUrl' => '/api/pay/notify/huifu-cashier',
        'refundRiskData' => env('HUIFU_CASHIER_REFUND_RISK_DATA', ''),
        'refundDeviceData' => env('HUIFU_CASHIER_REFUND_DEVICE_DATA', ''),
    ],
    
    // ============================================
    // 支付方式与平台映射配置（参考配置，实际存储在数据库）
    // ============================================
    'payment_channel_map' => [
        // 支付方式编号 => 配置键名（对应sys_config的name字段）
        100 => 'pay_wechat_channel',      // 微信支付
        101 => 'pay_alipay_channel',      // 支付宝支付
        106 => 'pay_scan_wechat_channel', // 微信扫码
        107 => 'pay_scan_alipay_channel', // 支付宝扫码
    ],
    
    // 默认平台映射（当数据库未配置时使用）
    'default_channels' => [
        100 => 'wechatPay',
        101 => 'alipayPay',
        106 => 'wechatPay',
        107 => 'alipayPay',
    ],*/
];