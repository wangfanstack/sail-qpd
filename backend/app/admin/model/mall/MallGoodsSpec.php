<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/10
 * Time: 12:29
 */

namespace app\admin\model\mall;

class MallGoodsSpec extends \app\common\model\mall\MallGoodsSpec
{
    public function values()
    {
        return $this->hasMany(MallGoodsSpecValue::class,'spec_id','id');
    }
}