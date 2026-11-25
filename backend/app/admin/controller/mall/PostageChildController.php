<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\PostageChildService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class PostageChildController extends BaseController
{
    use CurdController;

    #[Inject]
    protected PostageChildService $service;


    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get('postage_id'));
            $this->result($list);
        }
        return $this->fetch();
    }

    public function feeArea()
    {
        $id = $this->request->input('id');
        $result = $this->service->getPostageChildInfo($id);//信息
        $this->assign('info', $result['info'] ?? []);//信息
        if($this->request->isPost()){
            $data = $this->request->post();
            $result = $this->service->savePostageChildFeeArea($data);
            $this->result($result);
        }
        return $this->fetch();
    }

}