<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/3
 * Time: 16:16
 */

namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\ParamsGroupService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ParamsGroupController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ParamsGroupService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore(['id', 'group', 'title', 'remark', 'sort', 'status', 'type']);
            $this->validate($data, 'ParamsGroup.add');
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }

    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'group', 'title', 'remark', 'sort', 'status', 'type']);
        $this->validate($data, 'ParamsGroup.edit');
        $result = $this->service->save($data);
        $this->result($result);
    }

}