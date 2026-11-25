<?php

use app\common\utils\AccountHelper;
use app\common\utils\Captcha;

return [
    'extend' => [
        'captcha' => [
            'callback' => function ($value) {
                return (new Captcha())->check($value);
            },
            'message' => ':attribute error'
        ],
        // 邮箱格式校验（基础正则）
        'email' => [
            'callback' => function ($value) {
                return AccountHelper::isEmail($value);
            },
            'message' => ':attribute格式不正确'
        ],
        // 账号校验：手机号或邮箱（二者其一即可）
        'account' => [
            'callback' => function ($value) {
                return AccountHelper::isValidAccount($value);
            },
            'message' => ':attribute必须是手机号或邮箱'
        ],
    ],
    'typeMsg' => [
        'require' => ':attribute不能为空',
        'number' => ':attribute必须是数字',
        'between' => ':attribute必须在 :1 - :2 之间',
        'alpha' => ':attribute必须是纯字母',
        'gt' => ':attribute必须大于 :rule',
        'email' => ':attribute格式不正确',
        'account' => ':attribute必须是手机号或邮箱',
    ]
];