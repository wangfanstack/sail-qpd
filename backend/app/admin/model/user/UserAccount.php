<?php

namespace app\admin\model\user;

use app\admin\model\Users;

class UserAccount extends \app\common\model\user\UserAccount
{
    public function user()
    {
        return $this->hasOne(Users::class, 'id', 'uid')
            ->bind(['username', 'mobile', 'email', 'level']);
    }

}