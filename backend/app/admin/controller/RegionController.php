<?php


namespace app\admin\controller;

use app\admin\service\RegionService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class RegionController extends BaseController
{
    use CurdController;

    #[Inject]
    protected RegionService $service;

    public function getJsonList()
    {
        $data = $this->request->getMore(['area_code']);
        $list = $this->service->getJsonList($data);
        $this->result($list);
    }
}