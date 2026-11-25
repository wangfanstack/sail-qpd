<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\system;

use app\common\basic\BaseValidate;

class Coin extends BaseValidate
{
    protected $rule = [
        'id|币种ID' => 'require|number|between:1,50',
        'name_en|币种名称' => 'require|alpha',
        'name_cn|币种别名' => 'require',
        'places|小数位' => 'number',
    ];

    protected $scene = [
        'add' => ['id', 'name_en', 'name_cn', 'places'],
        'edit' => ['id', 'name_en', 'name_cn', 'places'],
    ];
}