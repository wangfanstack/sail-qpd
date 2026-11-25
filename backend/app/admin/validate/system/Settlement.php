<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\system;

use app\common\basic\BaseValidate;

class Settlement extends BaseValidate
{
    protected $rule = [
        'code|队列代码' => 'require|alpha',
        'name|任务名称' => 'require',
        'settle_space|执行间隔' => 'require|number|between:0,5000',
        'places|小数位' => 'number',
    ];

    protected $scene = [
        'add' => ['code', 'name', 'settle_space'],
        'edit' => ['name', 'settle_space'],
    ];
}