<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Address extends BaseValidate
{
    protected $rule = [
        'shipping_name|收件人姓名' => 'require',
        'shipping_tel|手机号' => 'require|mobile',
        'shipping_area|所在地区' => 'require',
        'shipping_address|详细地址' => 'require',
    ];

    protected $scene = [
        'add' => ['shipping_name','shipping_tel','shipping_area','shipping_address'],
        'edit' => ['shipping_name','shipping_tel','shipping_area','shipping_address'],
    ];
}