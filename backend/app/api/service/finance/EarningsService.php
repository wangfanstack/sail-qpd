<?php


namespace app\api\service\finance;

use app\api\model\finance\FinanceEarnings;
use app\api\model\system\SystemCoin;


class EarningsService
{
    /** @var FinanceEarnings 收益记录模型 */
    protected $model;

    public function __construct()
    {
        $this->model = new FinanceEarnings();
    }

    public function getList(int $uid, $args){
        $coin_id = $args['coin_id'];
        $class = $args['class'];
        $ex_type = $args['ex_type'];
        $start_date = $args['start_date'];
        $end_date = $args['end_date'];
        $page = $args['page'];
        $limit = $args['limit'];
        $coin_model = new SystemCoin();
        $c_info = $coin_model->find($coin_id);
        $where = [];
        $where[] = ['e.uid', '=', $uid];
        $where[] = ['e.active', '=', 1];
        //烧伤记录不返回
        $where[] = ['e.finish', '>', 0];
        if(!$c_info){
            return res()->fail('账户信息不存在');
        }
        if (!empty($class)) {
            $where[] = ['e.class', '=', $class];
        }
        if (!empty($ex_type)) {
            $where[] = ['e.ex_type', '=', $ex_type];
        }
        if (!empty($start_date)) {
            $start_date = strtotime($start_date . " 00:00:00") * 1000;
            $where[] = ['e.create_time', '>=', $start_date];
        }
        if (!empty($end_date)) {
            $end_date = strtotime($end_date . " 23:59:59") * 1000+999;
            $where[] = ['e.create_time', '<=', $end_date];
        }
        $bonusTypeArr = arrConfig()->getParam('bonus_type');
        $list = $this->model->getList($where, $page, $limit);
        foreach ($list as $key => $value) {
            $list[$key]['f_nick_name'] = hideNickName($value['f_nick_name']);
            $list[$key]['f_mobile'] = hideStr($value['f_mobile'] ?? '');
            $list[$key]['about'] = $bonusTypeArr[$value['class']];
        }
        return res()->success($list);
    }

    public function getConfigInfo($key){
        $ret = arrConfig()->getParams($key);
        return res()->success($ret[$key]);
    }
}