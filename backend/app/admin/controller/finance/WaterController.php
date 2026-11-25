<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\WaterService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class WaterController extends BaseController
{
    use CurdController;

    #[Inject]
    protected WaterService $service;

    public function index()
    {
        $coinArr = $this->service->waterCoin()->toArray();
        $this->assign('coinArr', $coinArr);
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }
}