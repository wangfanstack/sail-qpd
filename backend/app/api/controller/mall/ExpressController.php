<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\api\service\mall\ExpressService;
use DI\Attribute\Inject;

class ExpressController extends BaseController
{
    #[Inject]
    protected ExpressService $service;

    /**
     * Notes:获取商品物流信息
     */
    public function getExpressInfo()
    {
        list($order_sn) = $this->request->getMore([
            ['order_sn', ''],//订单号
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->getExpressInfo($uid,$order_sn);
        $this->result($result);
    }

    /**
     * Notes:提交物流信息
     */
    public function submitExpressInfo()
    {
        list($order_id, $express_name, $express_number) = $this->request->postMore([
            ['order_id', 0],//订单ID
            ['express_name', ''],//快递公司
            ['express_number', ''],//快递单号
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->submitExpressInfo($uid, $order_id, $express_name, $express_number);
        $this->result($result);
    }

}
