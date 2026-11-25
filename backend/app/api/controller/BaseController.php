<?php

namespace app\api\controller;

use app\common\basic\BaseController as Base;

class BaseController extends Base
{
    use \app\common\traits\JumpTrait;

    protected $user;
    protected $userId;
    protected $userName;

    public function initialize()
    {
        $this->user = $this->request->user; // 接收中间件传参
        // 未登录（公开接口）时统一为 0，避免 null 传入服务层 int 类型参数导致 TypeError
        $this->userId = (int)($this->user['id'] ?? 0);
        $this->userName = $this->user['username'] ?? null;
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
            $this->result(res()->fail($e->getMessage()));
        }
        return true;
    }

    /**
     * 严格校验接口是否为POST请求
     */
    protected function checkPostRequest()
    {
        if (!$this->request->isPost()) {
            $this->result(null, -1, '当前请求不合法!');
        }
    }
}