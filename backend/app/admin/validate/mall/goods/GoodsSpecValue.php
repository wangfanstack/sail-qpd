<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 9:53
 */

namespace app\admin\validate\mall\goods;

use app\common\basic\BaseValidate;

class GoodsSpecValue extends BaseValidate
{
    protected $rule = [
        'title|规格值名称' => 'require',
        'spec_id|规格Id' => 'require',
    ];

    protected $scene = [
        'add' => ['title', 'spec_id'],
        'edit' => ['title'],
    ];
}