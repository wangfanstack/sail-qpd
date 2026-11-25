<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\BrandService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class BrandController extends BaseController
{
    use CurdController;

    #[Inject]
    protected BrandService $service;

    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    public function delete()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->brandDelete($id);
        $this->result($result);
    }

    public function getJsonList()
    {
        $list = $this->service->getJsonList();
        $this->result($list);
    }
}