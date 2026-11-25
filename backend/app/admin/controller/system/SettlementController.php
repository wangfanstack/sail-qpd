<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\SettlementService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class SettlementController extends BaseController
{
    use CurdController;

    #[Inject]
    protected SettlementService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            // 验证器是否存在
            $class = $this->parseClass('validate', $this->request->parseControllerPath());
            if (class_exists($class)) {
                $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
            }
            $result = $this->service->settlementAdd($data);
            $this->result($result);
        }
        return $this->fetch();
    }

    public function save()
    {
        $data = $this->request->postMore([
            'id',
            'type',
            'code',
            'name',
            'settle_time',
            'settle_space',
            'settle_at',
            'settle_type',
            'about',
            'status',
        ]);
        //$this->validate($data, 'system.Settlement.edit');
        $result = $this->service->settlementSave($data);
        $this->result($result);
    }

    public function delete()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->settlementDelete($id);
        $this->result($result);
    }
}