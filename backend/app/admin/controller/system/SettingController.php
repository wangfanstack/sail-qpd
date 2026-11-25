<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/12
 * Time: 17:57
 */

namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\SettingService;
use DI\Attribute\Inject;

class SettingController extends BaseController
{
    #[Inject]
    protected SettingService $service;

    public function config()
    {
        $type = $this->request->route->param('type',0);
        $result = $this->service->getGroup($type);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        return $this->fetch();
    }

    public function save()
    {
        $data = $this->request->post();
        $result = $this->service->saveConfig($data);
        $this->result($result);
    }
}