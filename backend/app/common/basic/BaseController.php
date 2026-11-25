<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/17
 * Time: 17:23
 */

namespace app\common\basic;


use taoser\exception\ValidateException;
use think\helper\Str;

abstract class BaseController
{
    /**
     * Request实例
     * @var \app\common\basic\Request
     */
    protected $request;

    /**
     * 是否批量验证
     * @var bool
     */
    protected $batchValidate = false;

//    /**
//     * 构造方法
//     */
//    public function __construct()
//    {
//        $this->request = request();
//        $this->initialize();
//    }

    /**
     * 控制器复用开启时 相当于__construct
     * 该方法会在请求前调用
     */
    public function beforeAction(Request $request)
    {
        $this->request = $request;
        $this->initialize();
    }

    /**
     * @return mixed
     */
    abstract protected function initialize();

    /**
     * 验证数据
     * @access protected
     * @param array $data 数据
     * @param string|array $validate 验证器名或者验证规则数组
     * @param array $message 提示信息
     * @param bool $batch 是否批量验证
     * @return array|string|true
     * @throws ValidateException
     */
    protected function validate(array $data, string|array $validate, array $message = [], bool $batch = false)
    {
        if (is_array($validate)) {
            $v = new BaseValidate();
            $v->rule($validate);
        } else {
            if (strpos($validate, '.')) {
                // 支持场景
                [$validate, $scene] = explode('.', $validate);
            }
            $class = false !== strpos($validate, '\\') ? $validate : $this->parseClass('validate', $validate);
            $v = new $class();
            if (!empty($scene)) {
                $v->scene($scene);
            }
        }

        $v->message($message);

        // 是否批量验证
        if ($batch || $this->batchValidate) {
            $v->batch(true);
        }

        return $v->failException()->check($data);
    }

    public function parseClass(string $layer, string $name): string
    {
        $name = str_replace(['/', '.'], '\\', $name);
        $array = explode('\\', $name);
        $class = Str::studly(array_pop($array));
        $path = $array ? implode('\\', $array) . '\\' : '';

        $namespace = 'app';
        $appName = $this->request->app ? $this->request->app . '\\' : '';

        return $namespace . '\\' . $appName . $layer . '\\' . $path . $class;
    }
}