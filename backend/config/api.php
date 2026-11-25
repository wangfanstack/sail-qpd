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

    'app_alias' => 'api', // 应用别名

    //redis别名
    'redis' => [
        'user_info' => 'user_info', //登录信息
    ],

    'cookie' => [
        'token_name' => 'Authorization'
    ]
];