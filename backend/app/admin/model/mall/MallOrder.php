<?php

namespace app\admin\model\mall;


use app\admin\model\Shop;
use app\admin\model\Stores;

class MallOrder extends \app\common\model\mall\MallOrder
{
    public function shopInfo()
    {
        return $this->hasOne(Shop::class, 'id', 'shop_id')
            ->field('id,name')
            ->bind(['shop_name'	=> 'name']);
    }

    public function storeInfo()
    {
        return $this->hasOne(Stores::class, 'id', 'store_id')
            ->field('id,store_name')
            ->bind(['store_name'	=> 'store_name']);
    }
}