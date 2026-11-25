<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Stores extends BaseValidate
{
    protected $rule = [
        'store_name|门店名称' => 'require',
        'contact_mobile|联系手机号' => 'require|mobile',
        'contact_name|联系人' => 'require',
        'address|联系地址' => 'require',
    ];

    protected $scene = [
        'add' => ['store_name','contact_name','contact_mobile','address'],
    ];
}