<?php


namespace app\api\controller;


use app\api\service\ShopService;
use DI\Attribute\Inject;

class ShopController extends BaseController
{
    #[Inject]
    protected ShopService $service;

    public function join() {
        $post =$this->request->postMore([['name', ''],['mobile', '']
            ,['mobile_code', ''],['area', ''],['address', '']
            ,['house', ''],['license', ''],['logo', ''],['image', ''],['seat_x', ''],['seat_y', ''],['class', '']]);
        $this->validate($post, 'Shop.add');
        $result = $this->service->shopJoin($this->userId,$post);
        $this->result($result);
    }

    public function reapply() {
        $post =$this->request->postMore([['name', ''],['mobile', '']
            ,['mobile_code', ''],['area', ''],['address', '']
            ,['house', ''],['license', ''],['logo', ''],['image', ''],['seat_x', ''],['seat_y', ''],['class', '']]);
        $this->validate($post, 'Shop.edit');
        $result = $this->service->shop_reapply($this->userId,$post);
        $this->result($result);
    }

    public function applyInfo() {
        $result = $this->service->getApplyInfo($this->userId);
        $this->result($result);
    }

    public function classInfo() {
        $result = $this->service->getClassInfo($this->userId);
        $this->result($result);
    }
}