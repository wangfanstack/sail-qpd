<?php

namespace app\api\controller\user;

use app\api\controller\BaseController;
use app\api\service\user\BankService;
use DI\Attribute\Inject;


class BankController extends BaseController
{
    #[Inject]
    protected BankService $service;

    public function list()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['pay_type', null],['page', 1],['limit', 20]]);
        $result = $this->service->getList($uid, $get);
        $this->result($result);
    }
    public function info()
    {
        $uid = $this->userId;
        $get = $this->request->getMore([['id', 0]]);
        $result = $this->service->getInfo($uid, $get['id']);
        $this->result($result);
    }

    public function add()
    {
        $uid = $this->userId;
        $data = $this->request->postMore([['pay_type', null],['true_name', null],['pay_bank', null],['pay_card', null],['safe_pwd', '']]);
        $this->validate($data, 'Bank.add');
        $result = $this->service->addBank($uid, $data);
        $this->result($result);
    }

    public function edit()
    {
        $uid = $this->userId;
        $data = $this->request->postMore([['id', null],['pay_type', null],['true_name', null],['pay_bank', null],['pay_card', null],['safe_pwd', null]]);
        $this->validate($data, 'Bank.edit');
        $result = $this->service->editBank($uid, $data);
        $this->result($result);
    }

    public function delete()
    {
        $uid = $this->userId;
        $data = $this->request->postMore([['id'],['safe_pwd', '']]);
        $id = $data['id'] ?: 0;
        $safe_pwd = $data['safe_pwd'] ?? '';
        $result = $this->service->delBank($uid, $id,$safe_pwd);
        $this->result($result);
    }

    public function payType()
    {
        // 传 uid：pay_type=6 需按开关 + 灰度逐用户下发
        $this->result($this->service->getPayType((int)($this->userId ?? 0)));
    }

}
