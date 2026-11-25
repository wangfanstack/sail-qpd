<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\RoleService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class RoleController extends BaseController
{

    use CurdController;


    #[Inject]
    protected RoleService $service;

    /**
     * 定制列表
     * @return mixed
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $list = $this->service->getList($get, $this->admin['roles']);
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 定制返回json数据
     * @return array
     */
    public function getJsonList()
    {
        $list = [];
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $list = $this->service->getJsonList($get, $this->admin['roles']);
            $this->result($list);
        }
        $this->result($list);
    }
}