<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class PostageChild extends BaseValidate
{
    protected $rule = [
        'title|子模板名称' => 'require',
        'first_value|首重数额' => 'require',
        'first_money|首重收费' => 'require',
        'next_value|续重数额' => 'require',
        'next_money|续重收费' => 'require',
    ];

    protected $scene = [
        'add' => ['title', 'first_value', 'first_money', 'next_value', 'next_money'],
        'edit' => ['title', 'first_value', 'first_money', 'next_value', 'next_money'],
    ];
}