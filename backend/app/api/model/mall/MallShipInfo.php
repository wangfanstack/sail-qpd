<?php


namespace app\api\model\mall;

use support\Log;

class MallShipInfo extends \app\common\model\mall\MallShipInfo
{
    /**
     * 获取商品明细记录id
     * @param $ship_id [发货记记录id]
     * @return array
     */
    public function getOrderGoodsId($ship_id)
    {
        try {
            $where = [
                ['ship_id', '=', $ship_id],
            ];
            $list = $this->where($where)
                ->field('order_goods_id')
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}