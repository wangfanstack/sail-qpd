<?php

namespace app\admin\model\mall;

use app\common\model\mall\MallShipOrder as CMallShipOrder;
use support\Log;

class MallShipOrder extends CMallShipOrder
{
    /**
     * 获取发货记录id
     * @param $order_id
     * @param $express_number
     * @return int
     */
    public function getOrderShipList($order_id, $express_number)
    {
        try {
            $where = [
                ['sso.order_id','=',$order_id],
                ['ss.express_number','=',$express_number]
            ];
            $ship_id = $this->alias('sso')
                ->join(['mall_ship' => 'ss'],'sso.ship_id = ss.id','left')
                //->join(['mall_ship_info' => 'ssi'],'sso.ship_id = ssi.ship_id','left')
                ->where($where)
                ->value('ss.id');
            return $ship_id;
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return 0;
        }
    }
}