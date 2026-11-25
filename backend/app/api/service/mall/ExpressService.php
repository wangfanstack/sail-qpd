<?php

namespace app\api\service\mall;

use app\api\model\mall\MallOrder;
use app\api\model\mall\MallOrderGoods;
use app\api\model\mall\MallShip;
use app\api\model\mall\MallShipInfo;
use app\api\model\mall\MallShipOrder;
use app\common\service\CHttpResponse;


class ExpressService
{
    /**
     * Notes:获取商品物流信息
     * @param $uid
     * @param $order_sn
     * @return CHttpResponse
     */
    public static function getExpressInfo($uid,$order_sn)
    {
        if (empty($uid) || empty($order_sn)) {
            return res()->fail('无效操作');
        }
        //查询订单信息
        $MallOrderModel = new MallOrder();
        $order_info = $MallOrderModel->getOrderInfoByOrderSn($uid, $order_sn);
        if (empty($order_info)) {
            return res()->fail('订单不存在');
        }
        $order_info['cancel_time'] = formatTime($order_info['cancel_time']);
        $order_info['pay_time'] = formatTime($order_info['pay_time']);
        $order_info['ship_time'] = formatTime($order_info['ship_time']);
        $order_info['rec_time'] = formatTime($order_info['rec_time']);
        $order_info['create_time'] = formatTime($order_info['create_time']);

        //通过订单id查询物流信息
        $count = 0;
        $order_id = $order_info['id'];
        $MallShipOrderModel = new MallShipOrder();
        $express = $MallShipOrderModel->getExpressInfo($order_id);
        // 自提记录按同一结构返回：自提单无快递轨迹，但物流页仍应看到「自提」条目
        //（与订单详情 express_list 口径一致，不新增字段）
        $express = array_merge($express, (new MallShipOrder())->getSelfPickupList($order_id));
        if ($express) {
            $express_count = array_sum(array_column($express, 'quantity'));
            $MallShipInfoModel = new MallShipInfo();
            $MallOrderGoodsModel = new MallOrderGoods();
            foreach ($express as $index => $item) {
                if (!empty($item['info'])) {
                    // 倒序处理
                    $express_info = json_decode($item['info'], true);
                    $express_info['Traces'] = array_reverse($express_info['Traces']);
                    $express[$index]['info'] = $express_info;
                }

                $id = $MallShipInfoModel->getOrderGoodsId($item['ship_id']);         //获取所有商品明细记录表的id
                foreach ($id as $k => $it) {
                    $goods_list = $MallOrderGoodsModel->getOrderDetailList($it['order_goods_id'], $item['ship_id']);
                    $express[$index]['goods_list'][$k] = $goods_list;
                }
                if ($item['status'] == 3) {
                    $count += 1;
                }
                if (($count == count($express)) && $order_info['status'] == 2 && $order_info['quantity'] == $express_count) {            //已签收全部包裹自动更新订单状态
                    $data = [
                        'status' => 3,
                        'update_time' => msectime(),
                    ];
                    $order_where = [
                        'uid' => $uid,
                        'order_sn' => $order_sn,
                        'status' => 2
                    ];
                    $re = $MallOrderModel->where($order_where)->save($data);
                    if (!$re) {
                        setErrLog('函数 ExpressLogic > getExpressInfo > 自动更新订单状态失败');
                    }
                }
            }
        }

        $return = [];
        $return['order'] = $order_info;
        $return['express'] = $express;
        // 是否全部发货完毕：已发货+已退款 >= 总数量
        $return['ship_all_done'] = (($order_info['ship_quantity'] + $order_info['refund_quantity']) >= $order_info['quantity']) ? 1 : 0;
        return res()->success($return, '获取成功');
    }

    /**
     * Notes:提交物流信息
     * @param $uid
     * @param $order_id
     * @param $express_name
     * @param $express_number
     * @return CHttpResponse
     */
    public static function submitExpressInfo($uid, $order_id, $express_name, $express_number)
    {
        if (empty($uid) || empty($order_id) || empty($express_name) || empty($express_number)) {
            return res()->fail('参数不完整');
        }
        
        //查询订单信息
        $MallOrderModel = new MallOrder();
        $order_info = $MallOrderModel->where(['id' => $order_id, 'uid' => $uid])->find();
        if (empty($order_info)) {
            return res()->fail('订单不存在');
        }
        
        //检查订单状态
        if (!in_array($order_info['status'], [1, 2])) {
            return res()->fail('当前订单状态不允许提交物流信息');
        }
        
        //创建物流记录
        $MallShipModel = new MallShip();
        $ship_data = [
            'express_name' => $express_name,
            'express_number' => $express_number,
            'quantity' => $order_info['quantity'],
            'ship_time' => msectime(),
            'create_time' => msectime(),
        ];
        
        $ship_id = $MallShipModel->insertGetId($ship_data);
        if (!$ship_id) {
            return res()->fail('物流信息提交失败');
        }
        
        //关联订单与物流
        $MallShipOrderModel = new MallShipOrder();
        $ship_order_data = [
            'order_id' => $order_id,
            'ship_id' => $ship_id,
            'status' => 1, // 待发货
            'create_time' => msectime(),
        ];
        
        $ship_order_id = $MallShipOrderModel->insertGetId($ship_order_data);
        if (!$ship_order_id) {
            return res()->fail('物流信息提交失败');
        }
        
        //更新订单状态为已发货
        $order_update = [
            'status' => 2,
            'ship_time' => msectime(),
            'update_time' => msectime(),
        ];
        $MallOrderModel->where(['id' => $order_id])->save($order_update);
        
        return res()->success([], '物流信息提交成功');
    }
}