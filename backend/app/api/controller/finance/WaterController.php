<?php

namespace app\api\controller\finance;

use app\api\controller\BaseController;
use app\api\service\finance\WaterService;
use DI\Attribute\Inject;


class WaterController extends BaseController
{
    #[Inject]
    protected WaterService $service;

    public function list()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['coin_id', 0], ['type', ''], ['type_id', ''], ['start_date', ''], ['end_date', ''], ['page', 1], ['limit', 20]]);
        $result = $this->service->getList($uid, $get);
        $this->result($result);
    }

    public function type()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['coin_id', ''], ['type', 0]]);
        $result = $this->service->getType($uid, $get);
        $this->result($result);
    }

    public function config()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['type', 0], ['coin_id', 0], ['to_coin_id', 0]]);
        $result = $this->service->getConfig($uid, $get);
        $this->result($result);
    }

}
