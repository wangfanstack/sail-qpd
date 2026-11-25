<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\PayRecordService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class PayRecordController extends BaseController
{

    use CurdController;

    #[Inject]
    protected PayRecordService $service;

    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        $fromTable = $this->service->fromTable();
        $this->assign('group', $fromTable);
        return $this->fetch();
    }

    public function check()
    {
        if ($this->request->isPost()) {
            $post = $this->request->postMore(['id','status','about']);
            $result = $this->service->check($post);
            $this->result($result);
        }
        $data = $this->request->getMore(['id']);
        $return = $this->service->info($data['id']);
        $this->assign('info', $return['info']);
        return $this->fetch();
    }

    /**
     * 手动同步查单
     *
     * 场景：异步通知丢失/超时导致「用户已付款、支付记录仍为待支付」时，管理员输入
     * 支付单号/业务订单号，主动向支付平台确认支付结果并按幂等规则补单。
     * 权限节点：adminSyncPayRecord（见 sql/add_pay_record_sync_query_menu.sql）
     */
    public function syncQuery()
    {
        $this->checkPostRequest();
        $post = $this->request->postMore(['keyword']);
        $result = $this->service->syncQuery($post, (int)$this->adminId);
        $this->result($result);
    }
}