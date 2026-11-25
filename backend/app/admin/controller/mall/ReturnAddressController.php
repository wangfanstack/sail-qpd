<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\ReturnAddressService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ReturnAddressController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ReturnAddressService $service;

    /**
     * 退货地址列表
     */
    public function index()
    {
        if($this->request->isAjax()){
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 添加退货地址
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }

    /**
     * 编辑退货地址
     */
    public function edit()
    {
        list($id) = $this->request->getMore([
            ['id', 0]
        ], true);

        if ($this->request->isPost()) {
            $data = $this->request->post();
            $result = $this->service->edit($id, $data);
            $this->result($result);
        }

        $info = $this->service->info($id);
        $this->assign('info', $info);
        return $this->fetch();
    }

    /**
     * 删除退货地址
     */
    public function delete()
    {
        list($id) = $this->request->postMore([
            ['id', 0]
        ], true);

        $result = $this->service->delete($id);
        $this->result($result);
    }

    /**
     * 设置默认退货地址
     */
    public function setDefault()
    {
        list($id) = $this->request->postMore([
            ['id', 0]
        ], true);

        $result = $this->service->setDefault($id);
        $this->result($result);
    }
}
