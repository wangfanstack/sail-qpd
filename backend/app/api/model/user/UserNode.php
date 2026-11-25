<?php

namespace app\api\model\user;


use support\Log;

class UserNode extends \app\common\model\user\UserNode
{
    /**
     * 获取用户节点信息
     * @param $uid
     * @return array|[]]
     */
    public function getUserNodeInfo($uid):array{
        try {
            $where = [
                ['uid', '=', $uid],
            ];
            $u_info = $this->where($where)->find();
            return $u_info ? $u_info->toArray() : [];
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }
}