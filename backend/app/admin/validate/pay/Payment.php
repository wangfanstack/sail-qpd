<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\pay;

use app\common\basic\BaseValidate;

class Payment extends BaseValidate
{
    protected $rule = [
        'area_code|专区类型' => 'require',
        'title|标题' => 'require',
        'coin_id|支付方式' => 'require',
        'app|显示端' => 'require',
    ];

    protected $scene = [
        'add' => ['area_code', 'title', 'coin_id', 'app'],
        'edit' => ['area_code', 'title', 'coin_id', 'app'],
    ];
}