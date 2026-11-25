<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\EarningsService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class EarningsController extends BaseController
{
    use CurdController;

    #[Inject]
    protected EarningsService $service;

    public function detail()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getDetailList($this->request->get('id'));
            $this->result($list);
        }
        return $this->fetch();
    }
}