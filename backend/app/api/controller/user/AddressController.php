<?php

namespace app\api\controller\user;

use app\api\controller\BaseController;
use app\api\service\user\AddressService;
use DI\Attribute\Inject;


class AddressController extends BaseController
{
    #[Inject]
    protected AddressService $service;

    public function list()
    {
        $uid = $this->userId;
        $get = $this->request->get();
        $page = $get['page'] ?: 1;
        $limit = $get['limit'] ?: 20;

        $result = $this->service->getList($uid, $page, $limit);
        $this->result($result);
    }

    public function info()
    {
        $uid = $this->userId;
        $id = $this->request->get('id') ?? 0;
        $result = $this->service->getInfo($uid, $id);
        $this->result($result);
    }

    public function add() {
        $uid = $this->userId;
        $data = $this->request->postMore(['shipping_name','shipping_tel','shipping_area','shipping_address','shipping_house','is_default']);
        $this->validate($data, 'Address.add');
        $data['is_default'] = $data['is_default'] ?: 0;
        $result = $this->service->addAddress($uid, $data);
        $this->result($result);
    }

    public function edit() {
        $uid = $this->userId;
        $data = $this->request->postMore(['id', 'shipping_name','shipping_tel','shipping_area','shipping_address','shipping_house','is_default']);
        $this->validate($data, 'Address.add');
        $data['is_default'] = $data['is_default'] ?: 0;
        $result = $this->service->editAddress($uid, $data);
        $this->result($result);
    }

    public function default() {
        $uid = $this->userId;
        $data = $this->request->postMore(['id']);
        $data['is_default'] = 1;
        $result = $this->service->editAddress($uid, $data);
        $this->result($result);
    }

    public function delete() {
        $uid = $this->userId;
        $data = $this->request->postMore(['id']);
        $id = $data['id'] ?: 0;
        $result = $this->service->delAddress($uid, $id);
        $this->result($result);
    }
}
