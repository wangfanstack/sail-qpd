<?php

namespace app\admin\model\finance;


use app\common\model\Users;

class FinanceTransfer extends \app\common\model\finance\FinanceTransfer
{
    /**
     * 联查用户表手机号、邮箱等信息
     */
    public function touser()
    {
        return $this->hasOne(Users::class, 'id', 'to_uid');
    }

}