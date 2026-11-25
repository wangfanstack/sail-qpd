<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class UserAgent extends BaseValidate
{
    protected $rule = [
        'service_name|代理名称' => 'require',
        'mobile|手机号' => 'require|mobile',
        'name|联系人' => 'require',
        'address|联系地址' => 'require',
        'area_code|服务区域' => 'require',
        'level|代理级别' => 'require|regex:/^[12]$/',
    ];

    protected $scene = [
        'add' => ['service_name','mobile','name','address','area_code','level'],
    ];
}