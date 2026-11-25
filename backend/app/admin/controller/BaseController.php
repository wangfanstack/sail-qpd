<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/21
 * Time: 18:03
 */

namespace app\admin\controller;

use app\common\basic\BaseController as Base;
use support\View;
use think\helper\Str;

class BaseController extends Base
{
    use \app\common\traits\JumpTrait;

    /**
     * 当前登录管理员id
     * @var null
     */
    protected $adminId = null;

    /**
     * 当前登录管理员账号
     * @var null
     */
    protected $adminName = null;

    /**
     * 登录管理员信息
     * @var array [id,username,group_id]
     */
    protected $admin = [];

    public function initialize()
    {
        $this->admin = $this->request->admin; // 接收中间件传参
        $this->adminId = $this->admin['id'] ?? null;
        $this->adminName = $this->admin['name'] ?? null;
        $this->viewInit();
    }

    /**
     * 初始化视图参数
     */
    private function viewInit()
    {
        $appName = $this->request->app;
        $thisModule = $this->request->getAppAlias();
        $thisController = $this->request->parseControllerPath();
        $thisAction = $this->request->action;

        list($thisControllerArr, $jsPath) = [explode('.', $thisController), null];
        foreach ($thisControllerArr as $vo) {
            empty($jsPath) ? $jsPath = Str::snake($vo) : $jsPath .= '/' . Str::snake($vo);
        }
        $thisControllerJsPath = "{$appName}/js/{$jsPath}.js";
        $autoloadJs = file_exists(public_path('static/' . $thisControllerJsPath)) ? true : false;

        $data = [
            'adminModuleName' => '/' . $thisModule,
            'thisController' => $thisController,
            'thisAction' => $thisAction,
            'function' => "{$thisModule}/{$thisController}/{$thisAction}",
            'thisRequest' => Str::snake("{$thisModule}/{$thisController}/{$thisAction}"),
            'thisControllerJsPath' => "{$thisControllerJsPath}",
            'autoloadJs' => $autoloadJs,
            'version' => config('app.debug') ? time() : config('app.version', '1.0.0'),
            'csrf_token' => request()->session()->get('admin_csrf_token') ?: '',
        ];
        View::assign($data);
    }

    /**
     * 解析和获取模板内容 用于输出
     * @param string $template
     * @param array $vars
     * @return mixed
     */
    public function fetch($template = '', $vars = [])
    {
        $request = request();
        $plugin = $request->plugin ?? '';
        $handler = config($plugin ? "plugin.$plugin.view.handler" : 'view.handler');
        if (empty($template)) {
            // 根据请求解析模板
            $template = $this->request->parseActionPath();
        }
        return $handler::render($template, $vars);
    }

    /**
     * 模板变量赋值
     * @param string|array $name 模板变量
     * @param mixed $value 变量值
     * @return void
     */
    public function assign($name, $value = null)
    {
        View::assign($name, $value);
    }

    /**
     * 重写验证规则
     * @param array $data
     * @param array|string $validate
     * @param array $message
     * @param bool $batch
     * @return array|bool|string|true
     */
    public function validate(array $data, $validate = null, array $message = [], bool $batch = false)
    {
        try {
            if ($validate === null) {
                // 解析当前控制器
                $validate = $this->request->parseControllerPath() . '.' . $this->request->action;
                // 验证器是否存在
                $class = $this->parseClass('validate', $this->request->parseControllerPath());
                if (class_exists($class)) {
                    parent::validate($data, $validate, $message, $batch);
                }
            } else {
                parent::validate($data, $validate, $message, $batch);
            }
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        return true;
    }

    /**
     * 严格校验接口是否为POST请求
     */
    protected function checkPostRequest()
    {
        if (!$this->request->isPost()) {
            $this->error("当前请求不合法！");
        }
    }
}