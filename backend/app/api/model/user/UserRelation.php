<?php

namespace app\api\model\user;

use support\Log;

class UserRelation extends \app\common\model\user\UserRelation
{
    /**
     * 验证并获取推荐人信息
     * @param $uid
     * @return array
     */
    public function getRelationInfo($uid): array{
        try{
            $where = [
                ['uid', '=', $uid],
            ];
            $r_info = self::where($where)->find();
            return $r_info ? $r_info->toArray() : [];
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }
}