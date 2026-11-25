<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/18
 * Time: 10:22
 */

namespace app\common\basic;

class Request extends \support\Request
{
    /**
     * 控制器路径
     * @var string
     */
    private string $controllerPath;

    /**
     * 请求函数路径
     * @var string
     */
    private string $actionPath;

    protected $attrs = [];

    /**
     * 请求来源端
     * @var string
     */
    public string $platform;

    public function getContent()
    {
        return $this->rawBody();
    }

    public function getAttr($name)
    {
        return $this->attrs[$name] ?? null;
    }

    public function setAttr($name, $value)
    {
        $this->attrs[$name] = $value;
    }

    /**
     * @return array|mixed|null
     */
    public function getAppAlias(): mixed
    {
        return config($this->app . '.app_alias', $this->app);
    }

    public function getControllerName()
    {
        $ct = isset($this->controllerPath) ? $this->controllerPath : $this->parseControllerPath();
        $cts = explode('/', $ct);
        return end($cts);
    }

    /**
     * 解析控制器路径
     * @return string
     */
    public function parseControllerPath(): string
    {
        if (isset($this->controllerPath)) {
            return $this->controllerPath;
        }

        $space = 'app';
        if ($this->app) {
            $space .= '\\' . $this->app;
        }
        $space .= '\\controller\\';
        $suffix = config('app.controller_suffix', '');
        $ct = explode('\\', substr((string)($this->controller ?? ''), strlen($space)));
        $ii = count($ct) - 1;
        $path = [];
        foreach ($ct as $i => $v) {
            if ($i == $ii && $suffix) {
                $path[] = parseName(str_replace($suffix, '', $v));
            } else {
                $path[] = parseName($v);
            }
        }
        $this->controllerPath = implode('/', $path);
        return $this->controllerPath;
    }

    /**
     * 解析操作路径
     * @return string
     */
    public function parseActionPath(): string
    {
        if (isset($this->actionPath)) {
            return $this->actionPath;
        }
        $ct = isset($this->controllerPath) ? $this->controllerPath : $this->parseControllerPath();
        $this->actionPath = $ct . '/' . $this->action;
        return $this->actionPath;
    }

    public function isPost(): bool
    {
        return $this->method() == 'POST';
    }

    /**
     * 不过滤变量名
     * @var array
     */
    protected array $except = [];

    /**
     * 获取get参数
     * @param array $params
     * @param bool $suffix
     * @param bool $filter
     * @return array
     */
    public function getMore(array $params, bool $suffix = false, bool $filter = true): array
    {
        return $this->more($params, $suffix, $filter, 'get');
    }

    /**
     * 获取post参数
     * @param array $params
     * @param bool $suffix
     * @param bool $filter
     * @return array
     */
    public function postMore(array $params, bool $suffix = false, bool $filter = true): array
    {
        return $this->more($params, $suffix, $filter, 'post');
    }

    /**
     * 获取请求的数据
     *  [变量名,默认值,过滤方法]
     *  [[变量名,获取方式],默认值,过滤方法]
     * @param array $params
     * @param bool $suffix
     * @param bool $filter
     * @param string $method
     * @return array
     */
    public function more(array $params, bool $suffix = false, bool $filter = true, string $method = 'input'): array
    {
        $p = [];
        $i = 0;
        foreach ($params as $param) {
            if (!is_array($param)) {
                $v = $this->{$method}($param);
                $p[$suffix == true ? $i++ : $param] = $this->filterWord(is_string($v) ? trim($v) : $v, $filter && !in_array($param, $this->except));
            } else {
                if (!isset($param[1])) $param[1] = null;
                if (!isset($param[2])) $param[2] = '';
                if (is_array($param[0])) {
                    $name = $param[0][0];
                    $method = $param[0][1];
                    $keyName = $param[0][0];
                } else {
                    $name = $param[0];
                    $keyName = $param[0];
                }
                $v = $this->{$method}($name, $param[1]);
                $v = $param[2] ? call_user_func($param[2], $v) : $v;
                $p[$suffix == true ? $i++ : ($param[3] ?? $keyName)] = $this->filterWord(is_string($v) ? trim($v) : $v, $filter && !in_array($keyName, $this->except));
            }
        }
        return $p;
    }

    /**
     * 过滤接受的参数
     * @param $str
     * @param bool $filter
     * @return array|mixed|string|string[]
     */
    public function filterWord($str, bool $filter = true)
    {
        if (!$str || !$filter) return $str;
        // 把数据过滤
        $farr = [
            "/<(\\/?)(script|i?frame|style|html|body|title|link|meta|object|\\?|\\%)([^>]*?)>/isU",
            "/(<[^>]*)on[a-zA-Z]+\s*=([^>]*>)/isU",
            '/phar/is',
            "/select|join|where|drop|like|modify|rename|insert|update|table|database|alter|truncate|\'|\/\*|\.\.\/|\.\/|union|into|load_file|outfile/is"
        ];
        if (is_array($str)) {
            foreach ($str as &$v) {
                if (is_array($v)) {
                    foreach ($v as &$vv) {
                        if (!is_array($vv)) {
                            $vv = $this->replaceWord($farr, $vv);
                        }
                    }
                } else {
                    $v = $this->replaceWord($farr, $v);
                }
            }
        } else {
            $str = $this->replaceWord($farr, $str);
        }
        return $str;
    }

    /**
     * 替换
     * @param $farr
     * @param $str
     * @return array|string|string[]|null
     */
    public function replaceWord($farr, $str)
    {
        if (filter_var($str, FILTER_VALIDATE_URL)) {
            $url = parse_url($str);
            $host = $url['scheme'] . '://' . $url['host'];
            $str = $host . preg_replace($farr, '', str_replace($host, '', $str));
        } else {
            $str = preg_replace($farr, '', $str);
        }
        return $str;
    }

    /**
     * 请求来源端
     * @param $force
     * @return string
     */
    public function getPlatform($force = false)
    {
        $platform = 'h5';
        $userAgent = $this->header('User-Agent');
        if (str_contains($userAgent, 'MicroMessenger')) {
            if (strpos($userAgent, "miniprogram")) {
                // 微信小程序
                $platform = 'mpapp';
            } else {
                // 微信浏览器
                $platform = 'wxapp';
            }
        } elseif (strpos($userAgent, "uni-app") || strpos($userAgent, "Html5Plus")) {
            $platform = 'app';
        }
        return $platform;
    }

}