<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Shop extends BaseValidate
{
    protected $rule = [
        'mobile|手机号' => 'require|mobile',
        'name|店铺名称' => 'require',
        'area|所在地区' => 'require',
        'address|详细地址' => 'require',
        'class|分类' => 'require',
    ];

    protected $scene = [
        'add' => ['mobile','name','area','address','class'],
        'edit'=> ['mobile','name','area','address','class'],
    ];
}