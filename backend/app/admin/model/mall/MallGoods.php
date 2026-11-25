<?php

namespace app\admin\model\mall;


use app\common\model\File;

class MallGoods extends \app\common\model\mall\MallGoods
{
    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getImageAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:分享图片路径
     * @param $val
     * @return array
     */
    public function getShareImageAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:SKU图片路径
     * @param $val
     * @return array
     */
    public function getSkuImageAttr($val)
    {
        return getFilesAttr($val);
    }

    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

    public function setDisSiteAttr($value)
    {
        return json_encode($value);
    }

    public function getDisSiteAttr($value)
    {
        return json_decode($value, true);
    }

    public function brand()
    {
        return $this->hasOne(MallBrand::class);
    }

    public function desc()
    {
        return $this->hasOne(MallGoodsDescription::class, 'goods_id', 'id');
    }

    public function categorys()
    {
        //return $this->hasManyThrough(MallCategory::class, MallCategoryGoods::class, 'goods_id', 'id', 'id', 'category_id');
        return $this->belongsToMany(MallCategory::class, 'mall_category_goods', 'category_id', 'goods_id')->wherePivot('del_time', null);
    }

    public function sku()
    {
        return $this->hasOne(MallGoodsSku::class, 'goods_id', 'id');
    }

    public function file()
    {
        return $this->hasMany(File::class, 'from_id', 'id');
    }
}