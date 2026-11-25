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

use support\Request;

return [
    'debug' => env('APP_DEBUG', false),
    'error_reporting' => E_ALL,
    'default_timezone' => 'Asia/Shanghai',
    'request_class' => \app\common\basic\Request::class,
    'public_path' => base_path() . DIRECTORY_SEPARATOR . 'public',
    'runtime_path' => base_path(false) . DIRECTORY_SEPARATOR . 'runtime',
    'controller_suffix' => 'Controller',
    'controller_reuse' => true,

    // 静态资源（JS/CSS）版本号，用于生产环境强制浏览器更新缓存。
    // 每次修改 public/static 下的 JS/CSS 文件后，请将此版本号递增（如 1.0.2 -> 1.0.3），
    // 模板中所有带 ?v={$version} 的资源链接会自动带上新版本号，浏览器即拉取最新文件。
    'version' => '1.2.10',
];
