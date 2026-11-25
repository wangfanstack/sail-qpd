<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class Express extends BaseValidate
{
    protected $rule = [
        'name|快递公司名称' => 'require',
        'code|物流编码' => 'require',
    ];

    protected $scene = [
        'add' => ['name', 'code'],
        'edit' => ['name', 'code'],
    ];
}