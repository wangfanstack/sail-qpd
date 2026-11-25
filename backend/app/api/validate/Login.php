<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Login extends BaseValidate
{
    protected $rule = [
        'username|手机号' => 'require|mobile',
        'password|登录密码' => 'require|regex:/^(?![0-9]+$)(?![a-zA-Z]+$)[0-9A-Za-z]{8,16}$/'
    ];

    protected $scene = [
        'login' => ['username','password']
    ];
}