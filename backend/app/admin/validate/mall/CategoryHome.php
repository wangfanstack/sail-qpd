<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class CategoryHome extends BaseValidate
{
    protected $rule = [
        'b_type|关联类型' => 'require',
        'name|标题' => 'require',
        'subtitle|副标题' => 'require',
    ];

    protected $scene = [
        'add' => ['b_type','name'],
        'edit' => ['name','name'],
        'save' => ['name','name'],
    ];
}