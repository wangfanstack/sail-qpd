<?php

namespace app\api\model\mall;

use app\api\model\Shop;

class MallCart extends \app\common\model\mall\MallCart
{
    public function mallGoods($goods_id)
    {
        return $this->hasOne(MallGoods::class, 'goods_id')->where(['id'=>$goods_id]);
    }

    public function mallShop($shop_id)
    {
        return $this->hasOne(Shop::class, 'shop_id')->where(['id'=>$shop_id]);
    }

    public function mallGoodsSku($id)
    {
        return $this->hasOne(MallGoodsSku::class, 'goods_id')->where(['id'=>$id]);
    }

    /**
     * 购物车列表
     * @param $uid
     * @return MallCart[]|array|\think\Collection|\think\db\Query[]|\think\model\Collection
     */
    public function getShopCartList($uid)
    {
        try {
            $list = $this->alias('c')
                ->field('c.*,g.name,gs.price,gs.pv,gs.key_name,gs.image,gs.store')
                ->join('mall_goods g','g.id=c.goods_id','left')
                ->join('mall_goods_sku gs','gs.id=c.sku_id','left')
                ->where(['c.uid'=>$uid])
                ->select();
            return $list;
        }catch (\Exception $ex) {
            setErrLog('获取购物车', $ex);
            return [];
        }
    }
}