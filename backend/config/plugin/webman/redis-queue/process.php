<?php
return [
    'redis_consumer_fast'  => [
        'handler'     => Webman\RedisQueue\Process\Consumer::class,
        'count'       => 1, // 可以设置多进程同时消费
        'constructor' => [
            // 快消费者类目录
            'consumer_dir' => app_path() . '/queue/redis/fast'
        ]
    ],
    'redis_consumer_bonus'  => [
        'handler'     => Webman\RedisQueue\Process\Consumer::class,
        'count'       => 1, // 设置单进程消费
        'constructor' => [
            // 消费者类目录
            'consumer_dir' => app_path() . '/queue/redis/bonus'
        ]
    ],
    'redis_consumer_im'  => [
        'handler'     => Webman\RedisQueue\Process\Consumer::class,
        'count'       => 1, // IM 资料同步单进程消费，保证同一用户消息顺序
        'constructor' => [
            // 消费者类目录
            'consumer_dir' => app_path() . '/queue/redis/im'
        ]
    ]
];