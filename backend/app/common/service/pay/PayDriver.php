<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/12
 * Time: 10:12
 */

namespace app\common\service\pay;

use app\common\interfaces\PayInterface;
use support\Container;
use think\helper\Str;

abstract class PayDriver
{
    /**
     * 驱动器
     * @var
     */
    protected $drivers;
    /**
     * 驱动命名空间
     * @var null
     */
    protected $namespace = null;
    /**
     * 驱动配置
     * @var array|null
     */
    protected array|null $config = null;
    /**
     * 驱动器名称|通道名称
     * @var mixed|null
     */
    protected string|null $name = null;

    public function __construct(string $name, array $config = [])
    {
        $this->name = $name;
        $this->config = $config;
    }

    /**
     * 动态调用
     * @param $method
     * @param $arguments
     * @return mixed
     */
    public function __call($method, $arguments)
    {
        return $this->driver($this->name)?->{$method}(...$arguments);
    }

    abstract protected function getDefaultDriver();

    /**
     * 获取驱动实例
     * @param string|null $name
     * @return PayInterface|mixed
     */
    protected function driver(string $name = null)
    {
        $name = $name ?: $this->name;
        $name = $name ?: $this->getDefaultDriver();
        return $this->drivers[$name] = $this->getDriver($name);
    }

    /**
     * @param string|null $name
     * @return PayInterface|mixed
     */
    protected function getDriver(string $name = null)
    {
        return $this->drivers[$name] ?? $this->createDriver($name);
    }

    protected function getDriverType($name)
    {
        return $name;
    }

    /**
     * 创建驱动
     * @param string $name
     * @return mixed
     *
     */
    protected function createDriver(string $name)
    {
        $type = $this->getDriverType($name);

        $method = 'create' . Str::studly($type) . 'Driver';

        if (method_exists($this, $method)) {
            return $this->$method($name);
        }

        $class = $this->resolveClass($type);
        $this->name = $type;
        return $this->invokeClass($class);
    }


    /**
     * 获取驱动类
     * @param string $type
     * @return string
     */
    protected function resolveClass(string $type): string
    {
        if ($this->namespace || false !== strpos($type, '\\')) {
            $class = false !== strpos($type, '\\') ? $type : $this->namespace . Str::studly($type);
            if (class_exists($class)) {
                return $class;
            }
        }
        throw new \InvalidArgumentException("Driver [$type] not supported.");
    }

    /**
     * 实例化类
     * @param $class
     * @return PayInterface
     */
    protected function invokeClass($class)
    {
        if (!class_exists($class)) {
            throw new \RuntimeException('class not exists: ' . $class);
        }
        /** @var PayInterface $handle */
        $handle = Container::make($class, ['config' => $this->config]);

        $this->config = [];
        return $handle;
    }
}