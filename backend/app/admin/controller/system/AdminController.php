<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\AdminService;
use app\admin\traits\CurdController;
use app\queue\redis\bonus\CheckBonus;
use app\queue\redis\fast\DayWage;
use DI\Attribute\Inject;

class AdminController extends BaseController
{
    use CurdController;


    #[Inject]
    protected AdminService $service;

    public function index()
    {
        if ($this->request->isAjax()) {
            $data = $this->request->get();
            $data['roles'] = $this->admin['roles'];
            $list = $this->service->getList($data);
            $this->result($list);
        }
        return $this->fetch();
    }

    public function info()
    {
        $id = $this->adminId;
        if ($this->request->isPost()) {
        
            (new DayWage())->startWage();
            return $this->result('执行成功');
            $data = $this->request->postMore([
                'image',
                'password',
            ]);
            $data['id'] = $id;
            $result = $this->service->save($data);
            $this->result($result);
        }
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        return $this->fetch();
    }
}