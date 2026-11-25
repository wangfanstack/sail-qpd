<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\admin\validate;

use app\common\basic\BaseValidate;

class User extends BaseValidate
{
    protected $rule = [
        'mobile|手机号' => 'require|mobile',
        'password|登录密码' => 'require|regex:/^(?![0-9]+$)(?![a-zA-Z]+$)[A-Za-z\d$.@$!%*#?&]{8,16}$/',
        'password_confirm|确认密码' => 'require|confirm:password',
        'safe_password|交易密码' => 'require|regex:/^\d{6}$/',
        're_code|邀请码' => 'require',
        //'store_id|所属门店' => 'require',
    ];

    protected $scene = [
        'add' => ['mobile','password','password_confirm','re_code'],
        'reset' => ['password','safe_password'],
        'reset_password' => ['password'],
        'reset_safe_password' => ['safe_password'],
        'bind' => ['re_code'],
        'edit' => ['mobile'],
    ];
}