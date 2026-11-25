<?php

namespace app\api\controller\mall\goods;

use app\api\controller\BaseController;
use app\api\service\mall\goods\GoodsHistoryService;
use DI\Attribute\Inject;


class GoodsHistoryController extends BaseController
{
    #[Inject]
    protected GoodsHistoryService $service;
    public function goodsHistoryList()
    {
        $get = $this->request->get();
        $page = $get['page'] ?? 1;
        $limit = $get['limit'] ?? 20;
        $ret = $this->service->getGoodsHistoryList($this->userId,$page,$limit);
        $this->result($ret);
    }

}
