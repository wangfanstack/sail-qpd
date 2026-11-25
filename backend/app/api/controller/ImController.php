<?php

namespace app\api\controller;

use app\api\service\ImService;

/**
 * IM 服务控制器
 */
class ImController extends BaseController
{
    /**
     * IM 无感登录（商户同步用户）
     * 前端只需发起请求，后端自动取当前登录用户并调用 HiChat 同步，将 token 透传给前端。
     */
    public function silentLogin()
    {
        $data = null;
        try {
            $data = (new ImService())->silentLogin((int)$this->userId);
        } catch (\Throwable $e) {
            // 仅捕获 ImService 真实抛出的业务异常（HiChat 报错/网络失败等），转为标准错误响应
            setErrLog('IM 无感登录失败');
            $this->result(res()->fail($e->getMessage(), (int)($e->getCode() ?: -1)));
        }
        // 成功响应必须放在 try 之外：result() 内部会 throw HttpResponseException（框架的响应派发机制），
        // 该异常需穿透到框架 Handler 发送响应，绝不能被控制器级 try...catch 截获，否则成功响应会被吞掉并误报为 -1 失败
        $this->result(res()->success($data, '登录成功'));
    }
}
