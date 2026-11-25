<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\api\service\mall\CartService;
use DI\Attribute\Inject;

class CartController extends BaseController
{
    #[Inject]
    protected CartService $service;

    public function list()
    {
        $result = $this->service->list($this->userId);
        $this->result($result);
    }

    public function add()
    {
        $data = $this->request->postMore(['goods_id','sku_id','num']);
        $result = $this->service->add($this->userId, $data);
        $this->result($result);
    }

    public function delete()
    {
        $data = $this->request->postMore(['id']);
        $result = $this->service->delete($this->userId, $data);
        $this->result($result);
    }
}