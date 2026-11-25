<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\api\service\mall\OrderService;
use DI\Attribute\Inject;

class OrderController extends BaseController
{
    #[Inject]
    protected OrderService $service;

    public function confirm()
    {
        $data = $this->request->getMore(['type','goods_id','sku_id','num','cart_id','address_id']);
        if (!in_array($data['type'],[0,1])) {
            $this->error('无效操作');
        }
        if ($data['type'] == 0 && empty($data['cart_id'])) {
            $this->error('无效操作');
        }
        if ($data['type'] == 1 && (empty($data['goods_id']) || empty($data['sku_id']) || empty($data['num']))) {
            $this->error('无效操作');
        }
        $result = $this->service->confirm($this->userId, $data);
        $this->result($result);
    }

    public function add()
    {
        $data = $this->request->postMore(['type','goods_id','sku_id','num','cart_id','address_id','remarks','deposit_amount']);
        if (!in_array($data['type'],[0,1])) {
            $this->error('无效操作');
        }
        if ($data['type'] == 0 && empty($data['cart_id'])) {
            $this->error('无效操作');
        }
        if ($data['type'] == 1 && (empty($data['goods_id']) || empty($data['sku_id']) || empty($data['num']))) {
            $this->error('无效操作');
        }
        $data['store_id'] = $this->user['store_id'];
        if ($data['type'] == 0) {
            $result = $this->service->addCartOrder($this->userId, $data);
        } else {
            $result = $this->service->addOrder($this->userId, $data);
        }
        $this->result($result);
    }
    /**
     * Notes:商品列表
     */
    public function orderList()
    {
        list($status,$shop_id,$page, $limit) = $this->request->getMore([
            ['status', -1],//订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
            ['shop_id', 1],
            ['page', 1],
            ['limit', 10]
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->orderList($shop_id,$uid,$status,$page, $limit);
        $this->result($result);
    }

    /**
     * Notes: 订单详情
     */
    public function orderInfo()
    {
        list($order_id) = $this->request->getMore([
            ['order_id', 0]
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->getOrderInfo($uid,$order_id);
        $this->result($result);
    }

    /**
     * Notes:统计商城订单各个状态下的数量
     */
    public function statisticsOrder()
    {
        $uid = $this->userId ?? 0;
        $result = $this->service->getStatisticsOrderStatus($uid);
        $this->result($result);
    }

    /**
     * Notes:查询支付订单状态
     */
    public function orderPayResult()
    {
        list($order_sn) = $this->request->getMore([
            ['order_sn', '']
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->getOrderPayStatus($uid,$order_sn);
        $this->result($result);
    }

    /**
     * Notes:取消订单
     */
    public function orderCancel()
    {
        $order_id = $this->request->post('order_id');
        $uid = $this->userId ?? 0;
        $result = $this->service->orderCancel($uid,$order_id);
        $this->result($result);
    }

    /**
     * Notes:确认收货
     */
    public function orderTake()
    {
        $order_id = $this->request->post('order_id');
        $uid = $this->userId ?? 0;
        $result = $this->service->orderTake($uid, $order_id);
        $this->result($result);
    }

    /**
     * Notes:删除订单
     */
    public function orderDelete()
    {
        $order_id = $this->request->post('order_id');
        $uid = $this->userId ?? 0;
        $result = $this->service->orderDelete($uid, $order_id);
        $this->result($result);
    }

    /**
     * Notes:修改收货地址（未发货前）
     */
    public function editAddress()
    {
        $data = $this->request->postMore([
            ['order_id', 0],
            ['shipping_name', ''],
            ['shipping_tel', ''],
            ['shipping_area', ''],
            ['shipping_address', ''],
            ['shipping_house', ''],
        ]);
        $uid = $this->userId ?? 0;
        $result = $this->service->editAddress($uid, $data);
        $this->result($result);
    }

}
