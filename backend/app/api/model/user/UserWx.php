<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/31
 * Time: 9:24
 */

namespace app\api\model\user;

use app\api\model\Users;

class UserWx extends \app\common\model\user\UserWx
{
    public function user()
    {
        return $this->hasOne(Users::class, 'id', 'uid');
    }
}