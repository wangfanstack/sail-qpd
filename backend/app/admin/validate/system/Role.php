<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\system;

use app\common\basic\BaseValidate;

class Role extends BaseValidate
{
    protected $rule = [
        'name|角色名称' => 'require',
        'title|角色标题' => 'require',
        'rules|菜单权限' => 'require',
    ];

    protected $scene = [
        'add' => ['name', 'title', 'rules'],
        'edit' => ['name', 'title', 'rules'],
    ];
}