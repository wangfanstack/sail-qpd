<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\RechargeService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class RechargeController extends BaseController
{
    use CurdController;

    #[Inject]
    protected RechargeService $service;

    public function delete()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->rechageDelete($id);
        $this->result($result);
    }
}