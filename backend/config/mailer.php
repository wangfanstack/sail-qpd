<?php

/**
 * 邮件服务配置（SMTP）
 * 用于邮箱验证码发送，与短信服务 SMSService 同构。
 * 各参数通常可在系统后台「全局配置」中覆盖（sysConfig switch: code_email）。
 * 这里仅提供默认值，真实生产环境请通过环境变量或后台配置注入敏感信息。
 */

return [
    // SMTP 主机，例如 smtp.qq.com / smtp.exmail.qq.com / smtp.aliyun.com
    'host'       => env('MAIL_HOST', 'smtp.qiye.aliyun.com'),
    // SMTP 端口，通常为 465(SSL) 或 587(TLS)
    'port'       => (int) env('MAIL_PORT', 465),
    // 发件账户（通常为邮箱地址）
    'username'   => env('MAIL_USERNAME', 'service@perfectwell.net'),
    // 发件授权码（非邮箱登录密码）
    'password'   => env('MAIL_PASSWORD', 'yuanK2026@'),
    // 加密方式：ssl / tls / null
    'encryption' => env('MAIL_ENCRYPTION', 'ssl'),
    // 发件人显示名称
    'from_name'  => env('MAIL_FROM_NAME', 'service@perfectwell.net'),
    // 验证码邮件主题
    'subject'    => env('MAIL_SUBJECT', '邮箱验证码通知'),
    'body'       => env('MAIL_BODY', '【圆康运营管理】您的验证码是：'),
    // 管理员邮箱：接收「待处理业务」提醒（如提现申请、退货退款、人工退款工单）
    // 多个收件人用英文逗号分隔；留空则不发送（仅记录日志）
    'admin_email' => env('MAIL_ADMIN_EMAIL', '282822116@qq.com'),
    // 待处理业务提醒邮件主题前缀
    'admin_subject_prefix' => env('MAIL_ADMIN_SUBJECT_PREFIX', '【待处理】'),
];
