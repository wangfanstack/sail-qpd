<?php

namespace app\admin\model\mall;


class MallExpressInfo extends \app\common\model\mall\MallExpressInfo
{
    public function getExpressList($where)
    {
        $return = $this->alias('e')
            ->join(['mall_ship' => 's'], 's.id = e.ship_id','left')
            ->join(['mall_ship_order' => 'so'], 'so.ship_id = e.ship_id','left')
            ->join(['mall_order' => 'o'], 'o.id = so.order_id','left')
            ->field('e.*,o.shipping_tel,s.quantity,s.ship_time,s.rec_time')
            ->where($where)->order(['e.create_time'=>'desc', 'id'=>'desc'])->select();
        return $return;
    }
}