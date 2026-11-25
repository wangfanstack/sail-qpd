<?php

namespace app\admin\model\mall;


use app\admin\model\Shop;
use think\Exception;
use think\facade\Db;

class MallGoodsModel extends \app\common\model\mall\MallGoodsModel
{
    public function setSpecIdsAttr($value)
    {
        return json_encode($value);
    }

    public function getSpecIdsAttr($value)
    {
        return json_decode($value, true);
    }

    public function shop()
    {
        return $this->hasOne(Shop::class, 'id', 'shop_id');
    }

    public function saveSpecId(int $id)
    {
        if ($this->isEmpty()) {
            throw new Exception('model is empty');
        }
        $field = 'spec_ids';
        $sql = " 
IF($field IS NULL,JSON_ARRAY_APPEND(JSON_ARRAY(), '$', $id),
CASE
    WHEN JSON_CONTAINS($field, '$id') THEN $field
    ELSE JSON_ARRAY_APPEND($field, '$', $id)
END
)";
        return $this->data([$field => Db::raw($sql)])->save();
    }
}
