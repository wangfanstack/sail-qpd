<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/12
 * Time: 12:19
 */

$file = 'support/bootstrap.php'; // 需要替换内容的文件路径
$search = 'Route::load($paths);'; // 要搜索的字符串
$replacement = '\app\common\bootstrap\AppRouteLoad::load($paths);'; // 替换的新字符串

if (file_exists($file)) {
    // 读取文件内容
    $content = file_get_contents($file);
    // 执行替换
    $newContent = str_replace($search, $replacement, $content);
    // 写入新内容到文件
    file_put_contents($file, $newContent);
}