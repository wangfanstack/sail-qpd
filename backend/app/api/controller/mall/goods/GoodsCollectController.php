<?php


namespace app\api\controller\mall\goods;

use app\api\controller\BaseController;
use app\api\service\mall\goods\GoodsCollectService;
use DI\Attribute\Inject;

class GoodsCollectController extends BaseController
{
    #[Inject]
    protected GoodsCollectService $service;

    public function goodsCollect()
    {
        $get =$this->request->postMore(['goods_id']);
        if(empty($get['goods_id'])){
            $this->result([], -1, '未指定商品id');
        }
        if(empty($this->userId)){
            $this->result([], -1, '请先登录');
        }
        $res = $this->service->goodsCollect($this->userId, $get['goods_id']);
        $this->result($res);
    }

    public function goodsCollectList()
    {
        $get = $this->request->get();
        $page = $get['page'] ?? 1;
        $limit = $get['limit'] ?? 20;
        if(empty($this->userId)){
            $this->result([], -1, '请先登录');
        }
        $res = $this->service->getGoodsCollectList($this->userId, $page, $limit);
        $this->result($res);
    }
}