<?php

namespace app\admin\validate\shop;

use app\common\basic\BaseValidate;

class Shop extends BaseValidate
{
    protected $rule = [
        'username|用户' => 'require',
        'type|类型' => 'integer|in:0,1',
        'name|店铺名称' => 'require',
        'mobile|手机号' => 'require|mobile',
        'area|所在地区' => 'require|regex:/\d{6}/',
        'address|详细地址' => 'require',
        'house|门牌号' => 'require',
        'logo|店铺logo' => 'require',
        'image|背景图片' => 'require',
        'license|营业执照' => 'require',
        'safe_password|交易密码' => 'require|regex:/\d{6}/',
    ];
    protected $scene = [
        'add' => [
            'username',
            'type',
            'name',
            'mobile',
            'area',
            'address',
            'house',
            'logo',
            'image',
            'license',
            'safe_password'
        ],
    ];
}