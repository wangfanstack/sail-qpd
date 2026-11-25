<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/5
 * Time: 15:02
 */

namespace app\admin\validate;

use app\common\basic\BaseValidate;

class ParamsGroup extends BaseValidate
{
    protected $rule = [
        'group' => 'require',
        'title|分组名称' => 'require',
    ];

    protected $scene = [
        'add' => ['group', 'title'],
        'edit' => ['group', 'title'],
    ];
}