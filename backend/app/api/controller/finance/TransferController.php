<?php

namespace app\api\controller\finance;

use app\api\controller\BaseController;
use app\api\service\finance\TransferService;
use DI\Attribute\Inject;


class TransferController extends BaseController
{
    #[Inject]
    protected TransferService $service;
    /**
     * Notes: 转账记录列表
     */
    public function transferList()
    {
        list($coin_id,$start_time,$end_time,$page,$limit) = $this->request->getMore([
            ['coin_id', 0],
            ['start_time', ''],
            ['end_time', ''],
            ['page', 1],
            ['limit', 10],
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->transferList($uid,$coin_id,$start_time,$end_time,$page,$limit);
        $this->result($result);
    }
    /**
     * Notes: 转账操作
     */
    public function transferSend()
    {
        list($to_username,$coin_id,$amount,$safe_pwd) = $this->request->postMore([
            ['username', ''],
            ['coin_id', 0],
            ['amount', 0],
            ['safe_pwd', ''],
        ], true);
        $uid = $this->userId ?? 0;
        $username = $this->userName ?? '';
        $result = $this->service->transferSend($uid,$username,$to_username,$coin_id,$amount,$safe_pwd);
        $this->result($result);
    }
}
