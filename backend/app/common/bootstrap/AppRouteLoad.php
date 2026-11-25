<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/24
 * Time: 17:00
 */

namespace app\common\bootstrap;

use FastRoute\RouteCollector;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Webman\Route;
use Webman\Util;
use function FastRoute\simpleDispatcher;

class AppRouteLoad
{
    public static function load($paths = [])
    {
        // 扫描应用路由
        $appRoute = [];
        foreach (Util::scanDir(app_path()) as $path) {
            if (stripos($path, '.php') !== false) {
                continue;
            }
            if (is_dir($path = "$path/route")) {
                $dirIterator = new RecursiveDirectoryIterator($path, FilesystemIterator::FOLLOW_SYMLINKS);
                $iterator = new RecursiveIteratorIterator($dirIterator);
                /** @var \SplFileInfo $file */
                foreach ($iterator as $file) {
                    if ($file->isDir() || $file->getExtension() !== 'php') {
                        continue;
                    }
                    $appRoute[] = $file;
                }
            }
        }
        // 调整加载顺序
        $appRoute = array_merge($appRoute, $paths);
        if ($appRoute) {
            AppRoute::load($appRoute);
        }
    }

}

class AppRoute extends Route
{
    public static function load($paths)
    {
        if (!is_array($paths)) {
            return;
        }
        static::$dispatcher = simpleDispatcher(function (RouteCollector $route) use ($paths) {
            Route::setCollector($route);
            foreach ($paths as $configPath) {
                // 与parent::load不同的是这里，其他一致。
                if (is_file($configPath)) {
                    require_once $configPath;
                    continue;
                }

                $routeConfigFile = $configPath . '/route.php';
                if (is_file($routeConfigFile)) {
                    require_once $routeConfigFile;
                }
                if (!is_dir($pluginConfigPath = $configPath . '/plugin')) {
                    continue;
                }
                $dirIterator = new RecursiveDirectoryIterator($pluginConfigPath, FilesystemIterator::FOLLOW_SYMLINKS);
                $iterator = new RecursiveIteratorIterator($dirIterator);
                foreach ($iterator as $file) {
                    if ($file->getBaseName('.php') !== 'route') {
                        continue;
                    }
                    $appConfigFile = pathinfo($file, PATHINFO_DIRNAME) . '/app.php';
                    if (!is_file($appConfigFile)) {
                        continue;
                    }
                    $appConfig = include $appConfigFile;
                    if (empty($appConfig['enable'])) {
                        continue;
                    }
                    require_once $file;
                }
            }
        });
    }
}