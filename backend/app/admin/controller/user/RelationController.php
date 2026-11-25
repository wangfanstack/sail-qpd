<?php

namespace app\admin\controller\user;

use app\admin\controller\BaseController;
use app\admin\service\user\RelationService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class RelationController extends BaseController
{
    use CurdController;

    #[Inject]
    protected RelationService $service;
    public function index()
    {
        if ($this->request->isAjax()) {
            $data = $this->request->get();
            $data['admin_id'] = $this->adminId;
            $list = $this->service->getList($data);
            $this->result($list);
        }
        return $this->fetch();
    }
}