<?php


namespace app\api\model\mall;

use support\Log;

class MallShipOrder extends \app\common\model\mall\MallShipOrder
{
    /**
     * 获取订单物流信息
     * @param $order_id
     * @return array
     */
    public function getExpressInfo($order_id): array
    {
        try {
            $where = [
                ['e.type', '=', 0],
                ['si.order_id', '=', $order_id],
                // 仅快递发货：自提记录不复用快递轨迹结构，避免出现 e.* 为空的空记录
                ['s.ship_type', '=', 0],
            ];
            $field = 'e.id,e.ship_id,e.express_name,e.express_number,e.courier_number,e.info,e.status,e.time,s.quantity';
            $list = $this->alias('si')
                ->where($where)
                ->join(['mall_ship' => 's'], 's.id = si.ship_id and s.del_time is null', 'left')
                ->join(['mall_express_info' => 'e'], 'si.ship_id = e.ship_id', 'left')
                ->field($field)
                ->order('e.status', 'ASC')
                ->order('e.create_time', 'DESC')
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 订单自提记录（与快递项同结构，供用户端 express_list 合并展示；不新增接口字段）
     *
     * 说明：返回键集合与 getExpressInfo() 完全一致，前端按 express_name='自提' 区分，
     * 自提无运单号/轨迹。
     *
     * @param $order_id
     * @return array
     */
    public function getSelfPickupList($order_id): array
    {
        try {
            $list = $this->alias('so')
                ->join(['mall_ship' => 's'], 's.id = so.ship_id and s.del_time is null', 'inner')
                ->where('so.order_id', $order_id)
                ->where('s.ship_type', 1)
                ->field('s.id as ship_id,s.pickup_name,s.pickup_tel,s.quantity,s.ship_time')
                ->order('s.id', 'asc')
                ->select();
            $rows = $list ? $list->toArray() : [];
            $out = [];
            foreach ($rows as $r) {
                $shipTs = (int)($r['ship_time'] ?? 0);
                // 自提无运单：复用既有 express_number 返回「提货人(手机号)」，供物流页展示
                //（不新增字段；姓名/手机号均为选填，为空时返回空串）
                $pickupName = (string)($r['pickup_name'] ?? '');
                $pickupTel  = (string)($r['pickup_tel'] ?? '');
                // 两者均为选填：都空→空串；仅姓名→姓名；仅手机号→手机号；都有→姓名(手机号)
                if ($pickupName !== '' && $pickupTel !== '') {
                    $pickupText = $pickupName . '(' . $pickupTel . ')';
                } else {
                    $pickupText = $pickupName !== '' ? $pickupName : $pickupTel;
                }
                $out[] = [
                    'id'             => 0,
                    'ship_id'        => (int)$r['ship_id'],
                    'express_name'   => '自提',
                    'express_number' => $pickupText,
                    'courier_number' => null,
                    'info'           => null,
                    // 自提当场完成，按「已签收」语义返回，避免前端复用快递模板时显示「待揽件」
                    'status'         => 3,
                    'time'           => $shipTs > 0 ? date('Y-m-d H:i:s', (int)substr((string)$shipTs, 0, 10)) : '',
                    'quantity'       => (int)$r['quantity'],
                ];
            }
            return $out;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}