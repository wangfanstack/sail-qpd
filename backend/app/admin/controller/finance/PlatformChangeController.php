<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\PlatformChangeService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class PlatformChangeController extends BaseController
{
    use CurdController;

    #[Inject]
    protected PlatformChangeService $service;

    /**
     * 定制添加
     * @return mixed
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            // 验证器是否存在
            $class = $this->parseClass('validate', $this->request->parseControllerPath());
            if (class_exists($class)) {
                $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
            }
            $data['admin_id'] = $this->adminId;
            $data['admin_name'] = $this->adminName;
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }
}