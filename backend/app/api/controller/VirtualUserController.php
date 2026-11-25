<?php

namespace app\api\controller;

use app\common\basic\BaseController;
use app\common\service\UserCacheService;

/**
 * 虚拟用户公共接口（无需登录鉴权）
 */
class VirtualUserController extends BaseController
{
    protected function initialize()
    {
        // 公共接口，无需鉴权初始化
    }

    /**
     * 查询最新注册用户列表与全网累计总用户数
     * GET /api/virtual-user/latest
     * @return \support\Response
     */
    public function latest()
    {
        $service = new UserCacheService();
        try {
            $data = $service->getLatest(20);
        } catch (\Throwable $e) {
            // 缓存异常不应让公共接口 500
            return json(['code' => 0, 'msg' => '', 'data' => ['list' => [], 'total' => 0]]);
        }
        // 本接口无需鉴权，而列表中混有真实注册用户，账号/昵称必须脱敏后再输出
        foreach ($data['list'] as &$item) {
            $item['username']  = hideStr($item['username'] ?? '');
            $item['nick_name'] = hideNickName($item['nick_name'] ?? '');
        }
        unset($item);

        return json([
            'code' => 0,
            'msg'  => '',
            'data' => $data,
        ]);
    }
}
