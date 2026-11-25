<?php

namespace app\api\controller\user;

use app\api\controller\BaseController;
use app\api\service\user\AgentService;
use DI\Attribute\Inject;


class AgentController extends BaseController
{
    #[Inject]
    protected AgentService $service;

    public function info()
    {
        $uid = $this->userId;
        $result = $this->service->getInfo($uid);
        $this->result($result);
    }

    public function list()
    {
        $uid = $this->userId;
        $get = $this->request->get();
        $page = $get['page'] ?: 1;
        $limit = $get['limit'] ?: 20;

        $result = $this->service->getList($uid, $page, $limit);
        $this->result($result);
    }

    public function add() {
        $uid = $this->userId;
        $data = $this->request->postMore(['service_name','area_code','name','mobile','address','level']);
        $this->validate($data, 'UserAgent.add');
        $result = $this->service->addAgent($uid, $data);
        $this->result($result);
    }

    public function edit()
    {
        $uid = $this->userId;
        $data = $this->request->postMore(['uid','agent_per']);
        $data['uid'] = $data['uid'] ?: 0;
        $data['agent_per'] = $data['agent_per'] ?: 0;
        $result = $this->service->editAgent($uid, $data);
        $this->result($result);
    }

    public function cancel()
    {
        $uid = $this->userId;
        $data = $this->request->postMore(['uid']);
        $data['uid'] = $data['uid'] ?: 0;
        $data['status'] = 2;
        $result = $this->service->editAgent($uid, $data, 1);
        $this->result($result);
    }

}
