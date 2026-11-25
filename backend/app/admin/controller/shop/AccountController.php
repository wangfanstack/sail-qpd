<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/8
 * Time: 11:57
 */

namespace app\admin\controller\shop;

use app\admin\controller\BaseController;
use app\admin\model\system\SystemCoin;
use app\admin\service\shop\ShopService;
use app\admin\service\system\CoinService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class AccountController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ShopService $service;

    /**
     * 商户用户账户列表
     * @return mixed
     */
    public function accountList()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getShopAccounList($this->request->get());
            $this->result($list);
        }
        $systemCoin =new SystemCoin();
        $coinArr = $systemCoin->where(['type'=>1, 'status'=>1])->select();
        $this->assign('coinArr', $coinArr);
        return $this->fetch();
    }
}