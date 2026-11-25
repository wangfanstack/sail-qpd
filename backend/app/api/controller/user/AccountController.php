<?php

namespace app\api\controller\user;

use app\api\controller\BaseController;
use app\api\service\user\AccountService;
use DI\Attribute\Inject;


class AccountController extends BaseController
{
    #[Inject]
    protected AccountService $service;

    public function list()
    {
        $uid = $this->userId;
        $coin_id = $this->request->get('coin_id', 0);

        $result = $this->service->getList($uid, $coin_id);
        $this->result($result);
    }
}
