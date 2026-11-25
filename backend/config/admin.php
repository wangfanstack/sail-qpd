<?php
return [

    // 不需要验证登录的控制器
    'no_login_controller' => [
        'login',
    ],

    // 不需要验证登录的节点
    'no_login_node' => [
    ],

    // 不需要验证权限的控制器
    'no_auth_controller' => [
        'login',
        'index',
    ],

    // 不需要验证权限的节点
    'no_auth_node' => [

    ],

    'app_alias' => 'admin', // 应用别名

    //redis别名
    'redis' => [
        'admin_info' => 'admin_info', //登录信息key
        'system_menus' => 'system_menus', // 权限菜单
        'system_menus_relation' => 'system_menus_relation', // 权限菜单映射关系
        'system_admin_rule_relation' => 'system_admin_rule_relation', // 管理员权限映射关系
    ],

    // 异常模板文件（不带后缀，由视图引擎按 view_suffix=html 自动补全）
    'exception_tmpl' => '/app/common/view/exception',
    // 错误模板文件
    'error_tmpl' => '/app/common/view/error',
    // 跳转页面的成功模板文件
    'dispatch_success_tmpl' => '/app/common/view/dispatch_jump',
    // 跳转页面的失败模板文件
    'dispatch_error_tmpl' => '/app/common/view/dispatch_jump',

    'session' => [
        'token_name' => 'Authorization' //记录管理员登录凭证
    ],

    // 令牌安全配置
    'token' => [
        'bind_ip' => false,         // 是否将令牌与客户端 IP 绑定（严格模式可开启为 true）
        'max_lifetime' => 8 * 3600  // 令牌绝对有效期（秒），超过后强制重新登录；0 表示不限制
    ],
];