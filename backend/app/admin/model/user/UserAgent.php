<?php

namespace app\admin\model\user;

use app\admin\model\Users;

class UserAgent extends \app\common\model\user\UserAgent
{
    public function user()
    {
        return $this->hasOne(Users::class, 'id', 'uid')
            ->bind(['umobile' => 'mobile']);
    }

    public function total()
    {
        return $this->hasOne(UserTotal::class, 'uid', 'uid')
            ->bind(['t_username' => 'username','agent_amount', 'agent_balance','agent_bonus','agent_bonus1']);
    }
}