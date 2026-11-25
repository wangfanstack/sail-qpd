<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class Brand extends BaseValidate
{
    protected $rule = [
        'name|品牌名称' => 'require',
        'image|品牌LOGO' => 'require',
    ];

    protected $scene = [
        'add' => ['name', 'image'],
        'edit' => ['name', 'image'],
    ];
}