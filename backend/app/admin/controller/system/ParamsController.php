<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/3
 * Time: 16:16
 */

namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\ParamsService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ParamsController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ParamsService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore(['group_id', 'name', 'field', 'value',
                'tips', 'setup', 'validate_rule', 'sort', 'status', 'type', 'class']);
            $this->validate($data, 'Params.add');
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }

    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'group_id', 'name', 'field', 'value',
            'tips', 'setup', 'validate_rule', 'sort', 'status', 'class']);
        $data['type'] = $this->request->post('type');
        $this->validate($data, 'Params.edit');
        $result = $this->service->save($data);
        $this->result($result);
    }

}