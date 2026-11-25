<?php

namespace app\api\controller\finance;

use app\api\controller\BaseController;
use app\api\service\finance\RechargeService;
use DI\Attribute\Inject;

class RechargeController extends BaseController
{

    #[Inject]
    protected RechargeService $service;

    public function page()
    {
        $result = $this->service->page();
        $this->result($result);
    }

    public function list()
    {
        $get = $this->request->getMore([['coin_id', 1], ['type', 0], ['page', 1], ['limit', 20]]);
        $result = $this->service->list($this->userId, $get);
        $this->result($result);
    }

    public function add()
    {
        $post = $this->request->postMore([['coin_id', 1], ['type', 0],['amount',1]]);
        if ($post['amount'] <= 0) {
            $this->error('金额不正确');
        }
        $result = $this->service->add($this->userId, $post);
        $this->result($result);
    }
}