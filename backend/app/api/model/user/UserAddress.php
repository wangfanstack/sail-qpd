<?php

namespace app\api\model\user;

class UserAddress extends \app\common\model\user\UserAddress
{
    /**
     * Notes:用户地址列表
     * @param array $where
     * @param int $page
     * @param int $limit
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList(array $where, int $page, int $limit)
    {
        $return = $this->where($where)->page($page, $limit)->select();
        return !empty($return) ? $return->toArray() : [];
    }
}