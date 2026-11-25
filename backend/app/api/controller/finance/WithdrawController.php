<?php


namespace app\api\controller\finance;

use app\api\service\finance\WithdrawService;
use app\api\controller\BaseController;
use DI\Attribute\Inject;

class WithdrawController extends BaseController
{
    #[Inject]
    protected WithdrawService $service;

    public function index()
    {
        list($start_time,$end_time,$page,$limit) = $this->request->getMore([
            ['start_time', ''],
            ['end_time', ''],
            ['page', 1],
            ['limit', 10],
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->getList($uid,$start_time,$end_time,$page,$limit);
        $this->result($result);
    }

    public function add()
    {
        list($bank_id,$coin_id,$amount,$safe_pwd,$client_token) = $this->request->postMore([
            ['bank_id', ''],
            ['coin_id', 0],
            ['amount', 0],
            ['safe_pwd', ''],
            ['client_token', ''],
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->addWithdraw($uid,$bank_id,$coin_id,$amount,$safe_pwd,$client_token);
        $this->result($result);
    }
}