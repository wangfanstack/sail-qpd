<?php
/**
 * This file is part of webman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author    walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link      http://www.workerman.net/
 * @license   http://www.opensource.org/licenses/mit-license.php MIT License
 */

return [
    'default' => [
        'host' => env('REDIS_HOST', '192.168.8.185'),
        'password' => env('REDIS_PASSWORD', 'uCmpvaioIQQF6Jqj'),
        'port' => env('REDIS_PORT', 6379),
        'database' => env('REDIS_DATABASE', 0),
        'prefix' => env('REDIS_PREFIX', 'mall_2601_')
    ],

    // key别名映射 只用全局读取才写入
    'redis_mapping' => [
        'system_config' => 'system_config', // 系统配置参数
        'system_config_relation' => 'system_config_relation', // 系统配置组关系
    ]
];
