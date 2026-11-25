<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class Category extends BaseValidate
{
    protected $rule = [
        'name|分类名称' => 'require',
    ];

    protected $scene = [
        'add' => ['name'],
        'edit' => ['name'],
    ];
}