<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\admin\validate\finance;

use app\common\basic\BaseValidate;

class PlatformChange extends BaseValidate
{
    protected $rule = [
        'username|用户编号或手机号' => 'require',
        'coin_id|账户类型' => 'require',
        'type|操作类型' => 'require',
        'amount|变动数额' => 'require|gt:0',
    ];

    protected $scene = [
        'add' => ['username', 'coin_id', 'type', 'amount'],
    ];
}