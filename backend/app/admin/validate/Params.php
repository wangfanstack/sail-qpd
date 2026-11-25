<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\admin\validate;

use app\common\basic\BaseValidate;

class Params extends BaseValidate
{
    protected $rule = [
        'group_id|配置分类' => 'require',
        'name|配置名称' => 'require',
        'field|字段变量' => 'require',
        'value|字段值' => '',
        'tips|表单说明' => '',
        'setup|参数配置' => '',
        'validate_rule|验证规则' => '',
        'sort|排序' => 'number',
        'status' => '',
        'type' => '',
    ];

    protected $scene = [
        'add' => ['group_id', 'name', 'field'],
        'edit' => ['group_id', 'name', 'field'],
    ];
}