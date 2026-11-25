<?php

namespace app\api\controller;

use app\api\service\StoresService;
use DI\Attribute\Inject;


class StoresController extends BaseController
{
    #[Inject]
    protected StoresService $service;

    public function info()
    {
        $uid = $this->userId;
        $result = $this->service->getInfo($uid);
        $this->result($result);
    }

    public function list()
    {
        $result = $this->service->getList();
        $this->result($result);
    }

    public function add() {
        $uid = $this->userId;
        $data = $this->request->postMore(['store_name','contact_name','contact_mobile','address']);
        $this->validate($data, 'Stores.add');
        $result = $this->service->addStore($uid, $data);
        $this->result($result);
    }

    //门店会员列表
    public function members()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['keyword', ''], ['page', 1], ['limit', 20]]);
        $result = $this->service->getMembers($uid, $get);
        $this->result($result);
    }

    /**
     * Notes:门店订单列表
     */
    public function orderList()
    {
        list($status,$keyword,$page, $limit) = $this->request->getMore([
            ['status', -1],//订单状态（-1全部，0未使用，1已使用）
            ['keyword', ''],
            ['page', 1],
            ['limit', 10]
        ], true);
        $uid = $this->userId;
        $result = $this->service->orderList($uid,$keyword,$status,$page, $limit);
        $this->result($result);
    }

    public function orderInfo()
    {
        list($order_id) = $this->request->getMore([
            ['order_id', 0]
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->getOrderInfo($uid,$order_id);
        $this->result($result);
    }

    public function usedOrder()
    {
        $order_id = $this->request->post('order_id');
        $result = $this->service->useOrder($this->userId, $order_id);
        $this->result($result);
    }

    //门店会员签到记录
    public function signList()
    {
        list($keyword,$page, $limit) = $this->request->getMore([
            ['keyword', ''],
            ['page', 1],
            ['limit', 10]
        ], true);
        $uid = $this->userId;
        $result = $this->service->getSignRecords($uid, $keyword, $page, $limit);
        $this->result($result);
    }
}
