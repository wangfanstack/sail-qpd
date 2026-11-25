<?php


namespace app\admin\controller;

use app\admin\service\StoresService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class StoresController extends BaseController
{
    use CurdController;

    #[Inject]
    protected StoresService $service;

    //审核
    public function verify()
    {
        $this->checkPostRequest();
        list($id, $about, $active) = $this->request->postMore([
            ['id', 0],
            ['about', ''],
            ['active', null]
        ], true);
        $result = $this->service->storeVerify($id, $about, $active);
        $this->result($result);
    }

    //保存修改
    public function save()
    {
        $this->checkPostRequest();
        $agentData = $this->request->postMore([
            'id',
            'store_name',
            'about'
        ]);
        $result = $this->service->storeSave($agentData);
        $this->result($result);
    }

    public function cancel()
    {
        $data['id'] = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->storeSave($data, 1);
        $this->result($result);
    }

    public function delete()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        /*$result = $this->service->storeSave($id, $this->admin, 1);
        $this->result($result);*/
    }

    public function getJsonList()
    {
        $list = $this->service->getStoreArr(1);
        $this->result($list);
    }
}