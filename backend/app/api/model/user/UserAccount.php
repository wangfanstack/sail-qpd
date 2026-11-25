<?php

namespace app\api\model\user;

class UserAccount extends \app\common\model\user\UserAccount
{
    /**
     * Notes:获取账户信息【以列表形式返回单个账户或多个账户的信息】
     * @param array $where
     */
    public function getList(array $where)
    {
        $return = $this->alias('a')
            ->join('system_coin c','a.coin_id=c.id and c.status=1')
            ->where($where)->field('a.coin_id,c.name_cn,a.amount,a.d_amount,a.s_amount,c.places')->order(['a.coin_id'=>'asc'])->select();
        return !empty($return) ? $return->toArray() : [];
    }
}