<?php

namespace app\api\model\mall;

use support\Log;
use think\model\relation\HasMany;

class MallOrderGoods extends \app\common\model\mall\MallOrderGoods
{
    public function sku()
    {
        return $this->hasMany(MallGoodsSku::class, 'goods_id','goods_id')->bind([
            'image',
            'key',
            'key_name',
            'weight',
            'bulk',
            'price',
            'market_price',
            'cost_price',
            'store',
            'sale',
            'pv',
        ]);
    }

    /**
     * 拼接商品图片地址
     * @param $val
     * @return array
     */
    public function getGoodsImageAttr($val): array
    {
        return getFilesAttr($val);
    }


    /**
     * 获取订单商品明细详情
     * @param $order_id
     * @return array
     */
    public function getOrderGoodsList($order_id): array
    {
        try {
            $where = [];
            $where[] = ['og.order_id', '=', $order_id];
            $list = $this->alias('og')
                ->field('og.*, g.type_id, g.type as goods_type')
                ->join(['mall_goods' => 'g'], 'og.goods_id = g.id', 'left')
                ->where($where)
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * Notes:通过订单id获取订单明细
     * @param $id
     * @param $ship_id
     * @return array
     */
    public function getOrderDetailList($id, $ship_id): array
    {
        try {
            $where = [
                ['og.id', '=', $id],
                ['si.ship_id', '=', $ship_id],
            ];
            $info = $this->alias('og')
                ->join(['mall_ship_info' => 'si'], 'si.order_goods_id = og.id', 'left')
                ->where($where)
                ->field('og.*,si.quantity as ship_quantities')
                ->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    public function getCommentPage(int $uid, string $order_id): array
    {
        $where = [];
        $where[] = ['og.order_id', '=', $order_id];
        $where[] = ['o.status', '=', 4];
        $where[] = ['o.uid', '=', $uid];
        try {
        $list = $this->alias('og')
            ->with('sku') // 关联名称
            ->field('og.goods_id,og.pv,og.goods_name,og.goods_image,og.price,og.quantity,og.sku_id,og.key,og.key_name,og.weight,og.bulk,ifnull(c.id, "") as c_id')
            ->join(['mall_order'=>'o'],'og.order_id=o.id','left')
            ->join(['mall_goods_comment'=>'c'],'c.order_id=o.id','left')
            ->where($where)
            ->select();
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
        return $list->toArray();
    }
}