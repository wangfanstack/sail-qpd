<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/12
 * Time: 17:57
 */

namespace app\admin\controller\pay;

use app\admin\controller\BaseController;
use app\admin\service\pay\OfflineRecordService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class OfflineRecordController extends BaseController
{
    #[Inject]
    protected OfflineRecordService $service;
    use CurdController;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            // 验证器是否存在
            $this->validate($data,$this->request->parseControllerPath() . '.' . $this->request->action);
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }
}