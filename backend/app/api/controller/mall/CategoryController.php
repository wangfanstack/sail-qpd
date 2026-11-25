<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\api\service\mall\CategoryService;
use DI\Attribute\Inject;


class CategoryController extends BaseController
{
    #[Inject]
    protected CategoryService $service;
    public function categoryList()
    {
        $get = $this->request->get();
        $pid = $get['pid'] ?? 0;

        $ret = $this->service->getCategoryList($pid);
        $this->result($ret);
    }

}
