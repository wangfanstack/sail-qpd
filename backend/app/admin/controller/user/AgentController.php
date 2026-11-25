<?php


namespace app\admin\controller\user;


use app\admin\controller\BaseController;
use app\admin\service\user\AgentService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class AgentController extends BaseController
{
    use CurdController;

    #[Inject]
    protected AgentService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                'username',
                ['agent_per', 0]
            ]);
            $this->validate($data);
            $result = $this->service->add($data, $this->admin);
            $this->result($result);
        }
        return $this->fetch();
    }

    //审核
    public function verify()
    {
        $this->checkPostRequest();
        list($id, $about, $active) = $this->request->postMore([
            ['id', 0],
            ['about', ''],
            ['active', null]
        ], true);
        $result = $this->service->agentVerify($id, $about, $active);
        $this->result($result);
    }

    //保存修改
    public function save()
    {
        $this->checkPostRequest();
        $agentData = $this->request->postMore([
            'id',
            'qrcode',
        ]);
        $result = $this->service->agentSave($agentData);
        $this->result($result);
    }

    public function cancel()
    {
        $data['id'] = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->agentSave($data, 1);
        $this->result($result);
    }

    public function delete()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->agentSave($id, $this->admin, 1);
        $this->result($result);
    }
}