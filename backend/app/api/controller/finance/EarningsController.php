<?php

namespace app\api\controller\finance;

use app\api\controller\BaseController;
use app\api\service\finance\EarningsService;
use DI\Attribute\Inject;


class EarningsController extends BaseController
{
    #[Inject]
    protected EarningsService $service;

    public function list()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['coin_id', 0], ['class', ''], ['ex_type', ''], ['start_date', ''], ['end_date', ''], ['page', 1], ['limit', 20]]);
        $result = $this->service->getList($uid, $get);
        $this->result($result);
    }

    public function classList()
    {
        $key = 'bonus_type';
        $result = $this->service->getConfigInfo($key);
        $this->result($result);
    }

    public function exTypeList()
    {
        $key = 'ex_type';
        $result = $this->service->getConfigInfo($key);
        $this->result($result);
    }
}
