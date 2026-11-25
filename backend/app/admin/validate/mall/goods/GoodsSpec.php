<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 9:53
 */

namespace app\admin\validate\mall\goods;

use app\common\basic\BaseValidate;

class GoodsSpec extends BaseValidate
{
    protected $rule = [
        'title|规格名称' => 'require',
    ];

    protected $scene = [
        'add' => ['title'],
        'edit' => ['title'],
    ];
}