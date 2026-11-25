<?php


namespace app\admin\controller\user;


use app\admin\controller\BaseController;
use app\admin\model\system\SystemCoin;
use app\admin\service\system\CoinService;
use app\admin\service\user\AccountService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class AccountController extends BaseController
{
    use CurdController;

    #[Inject]
    protected AccountService $service;

    /**
     * 用户账户列表
     * @return mixed
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        $systemCoin =new SystemCoin();
        $coinArr = $systemCoin->where(['type'=>0, 'status'=>1])->select();
        $this->assign('coinArr', $coinArr);
        return $this->fetch();
    }
}