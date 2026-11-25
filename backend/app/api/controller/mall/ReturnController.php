<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\api\service\mall\ReturnService;
use DI\Attribute\Inject;

class ReturnController extends BaseController
{
    #[Inject]
    protected ReturnService $service;

    /**
     * 退货申请页面
     */
    public function applyPage()
    {
        list($order_id) = $this->request->getMore([
            ['order_id', 0]
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->applyPage($uid, $order_id);
        $this->result($result);
    }

    /**
     * 提交退货申请
     */
    public function apply()
    {
        $data = $this->request->postMore([
            'order_id',
            'return_type',
            'return_reason',
            'return_desc',
            'return_images',
            'goods_list'
        ]);
        $uid = $this->userId ?? 0;
        $result = $this->service->apply($uid, $data);
        $this->result($result);
    }

    /**
     * 退货申请列表
     */
    public function list()
    {
        list($page, $limit, $status_type) = $this->request->getMore([
            ['page', 1],
            ['limit', 10],
            ['status_type', '']
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->list($uid, $page, $limit, $status_type);
        $this->result($result);
    }

    /**
     * 退货申请详情
     */
    public function info()
    {
        list($return_id) = $this->request->getMore([
            ['return_id', 0]
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->info($uid, $return_id);
        $this->result($result);
    }

    /**
     * 填写退货物流信息
     */
    public function fillExpress()
    {
        $data = $this->request->postMore([
            'return_id',
            'express_company',
            'express_no'
        ]);
        $uid = $this->userId ?? 0;
        $result = $this->service->fillExpress($uid, $data);
        $this->result($result);
    }
}
