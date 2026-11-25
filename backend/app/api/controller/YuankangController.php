<?php

namespace app\api\controller;

use app\api\service\YuankangService;

/**
 * 圆康 AI 入口控制器
 *
 * ================= 接口契约（供前端对接） =================
 *
 * 接口名称：获取圆康 AI 入口（一次性登录码）
 * 请求方式：GET / POST
 * 请求路径：/api/yuankang/entry
 * 鉴权要求：需商城登录态。请求头 `Authorization: Bearer {token}`（兼容 `?token={token}`）
 * 请求参数：无
 *
 * 成功响应（HTTP 200）：
 * {
 *   "code": 0,
 *   "msg": "获取成功",
 *   "data": {
 *     "embed_url": "https://ai.caishen88.ai/embed?client_id=xxx&login_code=yyy",
 *     "login_code": "yyy",
 *     "expires_in": 90,
 *     "user": { "id": 1, "username": "u0001", "nick_name": "张三", "head_img": "" }
 *   }
 * }
 *
 * 失败响应：
 * { "code": -1, "msg": "圆康对接未配置，请联系管理员", "data": null }
 * 可能文案：圆康对接未配置，请联系管理员 / 圆康对接密钥错误，请联系管理员核对配置 /
 *          圆康应用已停用，请联系圆康开通 / 圆康用户标识格式不正确 / 圆康服务暂时不可用，请稍后再试
 *
 * 未登录（中间件拦截）：
 * { "code": 10000, "msg": "授权凭据不存在或已过期，请重新登录", "data": null }
 *
 * 前端使用方式：
 * 1. 用户已登录商城后，调用本接口取 `data.embed_url`；
 * 2. 用 WebView 或系统浏览器打开该链接（须在 `expires_in` 秒内，通常 90 秒）；
 * 3. 用户在圆康页面点一次「允许」即完成登录并进入产品，无需输入圆康账号密码；
 * 4. 链接过期或已消费时重新调用本接口换新码，**切勿缓存 embed_url**。
 *
 * 安全说明：client_secret 只存在于服务端，响应中不会包含任何密钥。
 * =========================================================
 */
class YuankangController extends BaseController
{
    /**
     * 获取圆康 AI 入口链接
     *
     * @return void
     */
    public function entry()
    {
        $data = null;
        try {
            // $this->userId 由 ApiTokenCheck 中间件经 initialize() 注入
            $data = (new YuankangService())->entry((int)$this->userId);
            //$data = (new YuankangService())->entry(109);
        } catch (\Throwable $e) {
            // 仅捕获服务层真实抛出的业务异常（配置缺失/上游错误/网络失败等），转为标准错误响应
            setErrLog('圆康获取入口失败');
            $this->result(res()->fail($e->getMessage(), (int)($e->getCode() ?: -1)));
        }
        // 成功响应必须放在 try 之外：result() 内部会 throw HttpResponseException（框架的响应派发机制），
        // 该异常需穿透到框架 Handler 发送响应，绝不能被控制器级 try...catch 截获，否则成功响应会被吞掉并误报为 -1 失败
        $this->result(res()->success($data, '获取成功'));
    }
}
