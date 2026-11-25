<?php
return [
    'default' => [
        'host' => 'redis://'.config('redis.default.host').':'.config('redis.default.port'),
        'options' => [
            'auth' => config('redis.default.password'), // 密码，字符串类型，可选参数
            'db' => 6,            // 队列数据库默认使用2
            'prefix' => config('redis.default.prefix'),       // key 前缀
            'max_attempts'  => 5, // 消费失败后，重试次数
            'retry_seconds' => 5, // 重试间隔，单位秒
        ]
    ],
];
