<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/30
 * Time: 11:33
 */

namespace app\admin\validate;

use app\common\basic\BaseValidate;

class Menus extends BaseValidate
{
    protected $rule = [
        'id' => 'require',
        'auth_type|类型' => 'require',
        'pid|父级菜单' => 'require',
        'title|名称' => 'require',
        'methods|请求方式' => 'requireIf:auth_type,2|requireIf:auth_type,3|checkMethods:post,get,put,delete',
        'route|路由地址' => 'requireIf:auth_type,2|requireIf:auth_type,3',
    ];

    protected $scene = [
        'add' => ['auth_type', 'pid', 'title', 'methods', 'route'],
        'edit' => ['id', 'auth_type', 'pid', 'title', 'methods', 'route'],
    ];

    protected function checkMethods($value, $rule)
    {
        $rule = explode(',', $rule);
        foreach ($value as $met) {
            if (!in_array($met, $rule)) {
                return '请重新选择请求方式';
            }
        }
        return true;
    }
}