<?php

namespace app\admin\controller\document;

use app\admin\controller\BaseController;
use app\admin\service\document\DocumentService;
use DI\Attribute\Inject;

class DocumentController extends BaseController
{
    #[Inject]
    protected DocumentService $service;

    /**
     * 文档已读记录列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }
}
