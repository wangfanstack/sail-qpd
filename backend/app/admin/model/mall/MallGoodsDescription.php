<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/15
 * Time: 12:01
 */

namespace app\admin\model\mall;

class MallGoodsDescription extends \app\common\model\mall\MallGoodsDescription
{
    public function setTagAttr($value)
    {
        return implode(',', $value);
    }
}