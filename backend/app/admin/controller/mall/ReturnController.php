<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\ReturnService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ReturnController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ReturnService $service;

    /**
     * 退货申请列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 退货申请列表数据
     */
    public function list()
    {
        list($page, $limit, $order_sn, $username, $status) = $this->request->getMore([
            ['page', 1],
            ['limit', 10],
            ['order_sn', ''],
            ['username', ''],
            ['status', '']
        ], true);

        $result = $this->service->list($page, $limit, $order_sn, $username, $status);
        $this->result($result);
    }

    /**
     * 退货申请详情
     */
    public function info()
    {
        list($id) = $this->request->getMore([
            ['id', 0]
        ], true);

        $info = $this->service->info($id);
        $this->assign('info', $info);
        return $this->fetch();
    }

    /**
     * 审核通过
     */
    public function pass()
    {
        list($id) = $this->request->postMore([
            ['id', 0]
        ], true);

        $result = $this->service->pass($id, $this->adminId, $this->admin['name']);
        $this->result($result);
    }

    /**
     * 审核拒绝
     */
    public function reject()
    {
        list($id, $reason) = $this->request->postMore([
            ['id', 0],
            ['reason', '']
        ], true);

        $result = $this->service->reject($id, $reason, $this->adminId, $this->admin['name']);
        $this->result($result);
    }

    /**
     * 确认收货并退款
     */
    public function confirmReceipt()
    {
        list($id) = $this->request->postMore([
            ['id', 0]
        ], true);

        $result = $this->service->confirmReceipt($id, $this->adminId, $this->admin['name']);
        $this->result($result);
    }

    /**
     * 退款完成
     */
    public function refundComplete()
    {
        list($id) = $this->request->postMore([
            ['id', 0]
        ], true);

        $result = $this->service->refundComplete($id, $this->adminId, $this->admin['name']);    
        $this->result($result);
    }

    /**
     * 发起退款
     */
    public function refund()
    {
        list($id) = $this->request->postMore([
            ['id', 0]
        ], true);
        if (empty($id) || (int)$id <= 0) {
            return $this->result(res()->fail('参数有误：缺少退款申请ID'));
        }

        $result = $this->service->refund((int)$id, $this->adminId, $this->admin['name']);
        $this->result($result);
    }

    /**
     * 保存退货地址并完成审核
     */
    public function saveReturnAddress()
    {
        list($id, $addressId) = $this->request->postMore([
            ['id', 0],
            ['address_id', 0]
        ], true);

        $result = $this->service->saveReturnAddress($id, $addressId, $this->adminId, $this->admin['name']);
        $this->result($result);
    }

    /**
     * 主动查询微信侧退款状态（运维对账用）
     * GET /admin/mall/return/verifyRefund?id=xxx
     */
    public function verifyRefund()
    {
        list($id) = $this->request->getMore([
            ['id', 0]
        ], true);

        $result = $this->service->verifyRefundStatus((int)$id);
        $this->result(res()->success($result));
    }
}
