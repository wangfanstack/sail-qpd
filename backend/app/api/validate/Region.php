<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/16
 * Time: 10:35
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Region extends BaseValidate
{
    protected $rule = [
        'seat_x|纬度值' => 'require',
        'seat_y|经度值' => 'require',
    ];

    protected $scene = [
        'seat' => ['seat_x', 'seat_y'],
    ];
}