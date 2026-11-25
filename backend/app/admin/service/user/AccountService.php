<?php

namespace app\admin\service\user;

use app\admin\model\system\SystemCoin;
use app\admin\model\user\UserAccount;
use app\admin\model\Users;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class AccountService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserAccount();
    }

    /**
     * Notes: 用户账户余额
     * @return \app\common\service\CHttpResponse
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        // mobile/email/username 来自关联用户表(user)，需加表别名前缀参与 where 条件
        // reg_time 是 user.create_time 的展示别名，需映射为真实字段，并按毫秒时间戳处理
        foreach ($where as &$cond) {
            if (!is_array($cond) || count($cond) !== 3) {
                continue;
            }
            if (in_array($cond[0], ['mobile', 'email', 'username'], true)) {
                $cond[0] = 'user.' . $cond[0];
            } elseif ($cond[0] === 'reg_time') {
                $cond[0] = 'user.create_time';
                // 前端 range 传的是秒级时间戳，user.create_time 以毫秒存储，需转换
                if ($cond[1] === 'between' && is_array($cond[2]) && count($cond[2]) === 2) {
                    $cond[2] = [(int)$cond[2][0] * 1000, (int)$cond[2][1] * 1000];
                }
            }
        }
        unset($cond);
        $coinArr = (new SystemCoin())->where(['type'=>0, 'status'=>1])->column('name_cn,places','id');
        $field = 'user.create_time as reg_time, user.mobile as mobile, user.email as email';
        foreach ($coinArr as $key=>$value){
            $field .= ',sum(case when coin_id='.$key.' then amount else 0 end) as amount_'.$key;
            $field .= ',sum(case when coin_id='.$key.' then s_amount else 0 end) as s_amount_'.$key;
            $field .= ',sum(case when coin_id='.$key.' then in_amount else 0 end) as in_amount_'.$key;
            $field .= ',sum(case when coin_id='.$key.' then out_amount else 0 end) as out_amount_'.$key;
        }
        $list = $this->model
            ->withJoin(['user' => ['username', 'mobile', 'email']])->where($where)
            ->field($field)->order('user.id desc')->group('uid')->paginate($limit)
            ->each(function ($item) use($coinArr){
                /** @var Users $item */
                $item['reg_time'] = formatTime($item['reg_time']);
                foreach ($coinArr as $key=>$value){
                    $item['amount_'.$key] = floatval($item['amount_'.$key]);
                    $item['s_amount_'.$key] = floatval($item['s_amount_'.$key]);
                    $item['in_amount_'.$key] = floatval($item['in_amount_'.$key]);
                    $item['out_amount_'.$key] = floatval($item['out_amount_'.$key]);
                }
            });
        return res()->success($list,'获取成功');
    }
}