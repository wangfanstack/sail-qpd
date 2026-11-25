<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/10
 * Time: 14:44
 */

namespace app\admin\controller\mall\goods;

use app\admin\controller\BaseController;
use app\admin\service\mall\goods\GoodsSkuService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class GoodsSkuController extends BaseController
{
    use CurdController;

    #[Inject]
    protected GoodsSkuService $service;

    public function getGoodsSkuList()
    {
        $list = $this->service->getGoodsSkuList($this->request->get('product_id'));
        $this->result($list);
    }
}