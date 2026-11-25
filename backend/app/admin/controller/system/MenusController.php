<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\MenusService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class MenusController extends BaseController
{
    use CurdController;

    #[Inject]
    protected MenusService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                'auth_type',
                'pid',
                'title',
                'methods',
                'route',
                'name',
                'icon',
                'sort',
                'auth_open',
                'status',
            ]);
            $this->validate($data, 'Menus.add');
            $result = $this->service->menusAdd($data);
            $this->result($result);
        }
        $id = $this->request->get('id');
        if ($id){
            $result = $this->service->getInfo($id);
            if ($result->isFail()) {
                $this->error($result);
            }
            $this->assign($result->getData());
        }
        return $this->fetch();
    }

    public function save()
    {
        $data = $this->request->postMore([
            'id',
            'auth_type',
            'pid',
            'title',
            'methods',
            'route',
            'name',
            'icon',
            'sort',
            'auth_open',
            'status',
        ]);
        $this->validate($data, 'Menus.edit');
        $result = $this->service->menusEdit($data);
        $this->result($result);
    }

    public function refreshCache()
    {
        $this->service->reloadCache();
        return $this->success('重载缓存成功');
    }

    public function getJsonList()
    {
        $getData = $this->request->get();
        $getData['role_id'] = $getData['role_id'] ?? $this->admin['roles'];
        $list = $this->service->getJsonList($getData);
        $this->result($list);
    }
}