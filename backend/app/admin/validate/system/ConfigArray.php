<?php


namespace app\admin\validate\system;

use app\common\basic\BaseValidate;

class ConfigArray extends BaseValidate
{
    protected $rule = [
        'field|参数名' => 'require',
        'name|参数别名' => 'require',
    ];

    protected $scene = [
        'add' => ['field', 'name'],
        'edit' => ['field', 'name'],
    ];
}