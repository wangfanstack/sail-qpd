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
    'listen' => 'http://localhost:' . env('SERVICE_PORT','8294'),
    'transport' => 'tcp',
    'context' => [],
    'name' => 'webman',
    'count' => 1, //cpu_count(),
    'user' => '',
    'group' => '',
    'reusePort' => false,
    'event_loop' => '',
    'stop_timeout' => 8, //设置时间长点，当执行reload时保证不会中断正在执行的队列
    'pid_file' => runtime_path() . '/webman.pid',
    'status_file' => runtime_path() . '/webman.status',
    'stdout_file' => runtime_path() . '/logs/stdout.log',
    'log_file' => runtime_path() . '/logs/workerman.log',
    'max_package_size' => 10 * 1024 * 1024,
    'logistic_free_num' => 5,//免费数量
    'logistic_url' => 'https://api.kdniao.com/Ebusiness/EbusinessOrderHandle.aspx', //快递鸟api
    'EBusinessID' => [
        'EBusinessID' => '',
        'EBusinessID1' => '',
    ],
    'EBappKey' => [
        'appKey' => '',
        'appKey1' => '',
    ],
];
