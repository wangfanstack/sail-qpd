<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class User extends BaseValidate
{
    protected $rule = [
        'mobile|账号' => 'require|account',
        'account|账号' => 'require|account',
        'mobile_code|验证码' => 'require',
        'password|登录密码' => 'require|regex:/^(?![0-9]+$)(?![a-zA-Z]+$)[A-Za-z\d$.@$!%*#?&]{8,16}$/',
        'password_confirm|确认密码' => 'require|confirm:password',
        'safe_password|交易密码' => 'require|regex:/[0-9]{6,6}$/',
        're_code|邀请码' => 'require',
        'store_id|所属门店' => 'require',
    ];

    protected $scene = [
        'add' => ['mobile','mobile_code','password','password_confirm','store_id'],
        'edit_password' => ['password','password_confirm'],
        'forget_password' => ['account','mobile_code','password','password_confirm'],
        'bind' => ['re_code'],
    ];
}