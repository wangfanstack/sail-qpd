<?php


namespace app\api\service\user;

use app\api\model\user\UserAccount;

class AccountService
{
    private UserAccount $model;

    public function __construct()
    {
        $this->model = new UserAccount();
    }

    public function getList(int $uid, $coin_id=0){
        $where = [
            ['uid', '=', $uid]
        ];
        if(!empty($coin_id)){
            $where[] = ['coin_id', '=', $coin_id];
        }
        $list = $this->model->getList($where);
        return res()->success($list);
    }
}