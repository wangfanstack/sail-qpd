<?php


namespace app\api\service\finance;

use app\api\model\finance\FinanceTransfer;
use app\api\model\finance\FinanceWater;
use app\api\model\finance\FinanceWithdraw;
use app\api\model\system\SystemCoin;
use app\api\model\system\SystemConfigRecharge;
use app\api\model\system\SystemConfigTransfer;
use app\api\model\system\SystemConfigTransform;
use app\api\model\system\SystemConfigWithdraw;
use app\common\model\system\SystemWaterType;
use app\common\model\user\UserWaterType;
use think\db\Query;

class WaterService
{
    /** @var FinanceWater 流水记录模型 */
    protected $model;

    public function __construct()
    {
        $this->model = new FinanceWater();
    }

    public function getList(int $uid, $args){
        $coin_id = $args['coin_id'];
        $type = $args['type'];
        $type_id = $args['type_id'];
        $start_date = $args['start_date'];
        $end_date = $args['end_date'];
        $page = $args['page'];
        $limit = $args['limit'];
        $coin_model = new SystemCoin();
        $c_info = $coin_model->find($coin_id);
        if(!$c_info){
            return res()->fail('账户信息不存在');
        }
        $water_suffix = '_'.$c_info['name_en'];
        $where = [];
        $where[] = ['f.uid', '=', $uid];
        if(!empty($type_id)){
            $t_info = (new SystemWaterType())->find($type_id);
            $type_code = $t_info['code'] ?? '';
            $where[] = ['f.type_code', '=', $type_code];
        }else{
            if(!empty($type)){
                $args = [
                    'coin_id'=>$coin_id,
                    'type'=>$type
                ];
                $t_list = self::getType($uid, $args)->getData();
                if(!empty($t_list)){
                    $type_codes = array_keys($t_list);
                    $where[] = ['f.type_code', 'in', $type_codes];
                }
            }
        }
        if (!empty($start_date)) {
            $start_date = strtotime($start_date . " 00:00:00") * 1000;
            $where[] = ['f.create_time', '>=', $start_date];
        }
        if (!empty($end_date)) {
            $end_date = strtotime($end_date . " 23:59:59") * 1000+999;
            $where[] = ['f.create_time', '<=', $end_date];
        }
        $list = $this->model->getList($where, $water_suffix, $page, $limit);
        foreach ($list as $key=>$value){
            $t_str = '';
            if($value['class'] == 1){
                $t_str .= "冻结";
            }elseif($value['class'] == 2){
                $t_str .= "锁仓";
            }
            if($value['is_fee'] == 1){
                $t_str .= "手续费";
            }
            if(!empty($t_str)){
                $list[$key]['type_name'] .= '('.$t_str.')';
            }
            $list[$key]['about_text'] = '';//如果有优先要显示的备注内容把值写入
        }
        return res()->success($list);
    }

    public function getType($uid, $args){
        $coin_id = $args['coin_id'];
        $type = $args['type'];
        $type_Model = new SystemWaterType();
        $where = [];
        $whereOr = 'coin_ids=""';
        $t_where = [];
        if (!empty($coin_id)) {//币种账户
            $where[] = ['coin_ids', 'find in set', $coin_id];
            $t_where[] = ['coin_id', '=', $coin_id];
        }
        if (!empty($type)) {//收支类型
            $where[] = ['type', '=', $type];
            $whereOr .= ' and type='.$type;
        }
        //用户产生过的流水类型
        $t_where[] = ['uid', '=', $uid];
        $t_info = (new UserWaterType())->where($t_where)->find();
        $types = !empty($t_info['types']) ? json_decode($t_info['types']) : [];
        if(!empty($types)) {
            $where[] = ['code', 'in', $types];
            $whereOr .= ' and code in("' . implode('","', $types) . '")';
            $list = $type_Model->where(function (Query $query) use ($where) {
                $query->where($where);
            })->whereOr($whereOr)->column('id,code,name,about', 'id');
        }else{
            $list = [];
        }
        return res()->success($list);
    }

    public function getConfig($uid, $args){
        $type = $args['type'];//1=充值、2=转账、3=兑换、4=提现
        $coin_id = $args['coin_id'];
        $to_coin_id = $args['to_coin_id'];//兑换到
//        if(!$coin_id){
//            return res()->fail('账户信息不存在');
//        }
        $result = [];
        $coinArr = (new SystemCoin())->column('name_cn','id');

        //充值
        if(empty($type) || $type == 1){
            $c_recharge_model = new SystemConfigRecharge();
            $recharge_status = 0;
            $where = [];
            if($coin_id>0){
                $where = [
                    ['coin_id', '=', $coin_id]
                ];
            }

            $recharge_list = $c_recharge_model->where($where)->withoutField('create_time,update_time,del_time')->select()
                ->each(function ($item) use($coinArr, &$recharge_status){
                    /** @var SystemConfigRecharge $item */
                    $item['coin_name'] = $coinArr[$item['coin_id']];
                    if($item['status'] == 1){
                        $recharge_status = 1;
                    }
                });
            if(!empty($list)){
                $recharge_list = $list->toArray();
            }
            $result['recharge']['status'] = $recharge_status;
            $result['recharge']['list'] = $recharge_list;
        }

        //转账
        if(empty($type) || $type == 2){
            $c_transfer_model = new SystemConfigTransfer();
            $transfer_status = 0;
            $where = [];
            if($coin_id>0){
                $where = [
                    ['coin_id', '=', $coin_id]
                ];
            }
            $transfer_list = $c_transfer_model->where($where)->withoutField('create_time,update_time,del_time')->select()
                ->each(function ($item) use($uid, $coinArr, &$transfer_status){
                    /** @var SystemConfigTransfer $item */
                    $item['coin_name'] = $coinArr[$item['coin_id']];
                    if($item['status'] == 1){
                        $transfer_status = 1;
                    }
                    $item['is_open'] = true;
                    $item['msg'] = '';
                    if($item['space'] > 0){
                        //在这个时间段用户是否有转账记录
                        $time = time(); // 获取当前时间
                        $last_time = ($time - $item['space'] * 3600) *1000; // 减去N小时
                        $t_where = [
                            ['uid', '=', $uid],
                            ['coin_id', '=', $item['coin_id']],
                            ['create_time', '>', $last_time]
                        ];
                        $t_info = (new FinanceTransfer())->where($t_where)->field('coin_id,create_time')->find();
                        $t_info = !empty($t_info) ? $t_info->toArray() : [];
                        if(!empty($t_info)){
                            $item['is_open'] = false;
                            $item['msg'] = '在间隔'.$item['space'].'小时内只允许转账一次，最近转账时间【'.$t_info['create_time'].'】';
                        }
                    }
                });
            if(!empty($list)){
                $transfer_list = $list->toArray();
            }
            $result['transfer']['status'] = $transfer_status;
            $result['transfer']['list'] = $transfer_list;
        }

        //兑换
        if(empty($type) || $type == 3) {
            $c_transform_model = new SystemConfigTransform();
            $transform_status = 0;
            $where = [];
            if($coin_id>0){
                $where = [
                    ['coin_id', '=', $coin_id]
                ];
            }
            if ( ! empty($to_coin_id)) {
                $where['to_coin_id'] = $to_coin_id;
            }
            $transform_list = $c_transform_model->where($where)->withoutField('create_time,update_time,del_time')->select()
                ->each(function ($item) use ($coinArr, &$transform_status) {
                    $item['coin_name'] = $coinArr[$item['coin_id']];
                    $item['to_coin_name'] = $coinArr[$item['to_coin_id']];
                    /** @var SystemConfigTransfer $item */
                    if ($item['status'] == 1) {
                        $transform_status = 1;
                    }
                });
            if (!empty($list)) {
                $transform_list = $list->toArray();
            }
            $result['transform']['status'] = $transform_status;
            $result['transform']['list'] = $transform_list;
        }

        //提现
        if(empty($type) || $type == 4) {
            $c_withdraw_model = new SystemConfigWithdraw();
            $withdraw_status = 0;
            $where = [];
            if($coin_id>0){
                $where = [
                    ['coin_id', '=', $coin_id]
                ];
            }
            $withdraw_list = $c_withdraw_model->where($where)->withoutField('create_time,update_time,del_time')->select()
                ->each(function ($item) use ($uid, $coinArr, &$withdraw_status) {
                    $balance = account($uid)->coinId($item['coin_id'])->balance();
                    if($item['with_max_per']>0){
                        $balance = mul($balance, $item['with_max_per']);
                    }
                    if($balance<$item['with_max']){
                        $item['with_max'] = $balance;
                    }

                    if ($item['with_max'] > $balance) {
                        return res()->fail('账户余额不足');
                    }
                    /** @var SystemConfigTransfer $item */
                    $item['coin_name'] = $coinArr[$item['coin_id']];
                    if ($item['status'] == 1) {
                        $withdraw_status = 1;
                    }
                    $item['is_open'] = true;
                    $item['msg'] = '';
                    if ($item['day_type'] == 1) {
                        $day = explode(',', (string)($item['day'] ?? ''));
                        //获取今天为周几
                        $week = date('N', time());
                        $weekStr = [];
                        $arr = array_combine(range(1, 7), ['一', '二', '三', '四', '五', '六', '日']);
                        foreach ($arr as $index => $value) {
                            if (in_array($index, $day)) {
                                $weekStr[] = $value;
                            }
                        }
                        $item['msg'] = '周' . implode(",", $weekStr) . '的';
                        if (!in_array($week, $day)) {
                            $item['is_open'] = false;
                        }
                    } else if ($item['day_type'] == 2) { //如果为月
                        $day = explode(',', (string)($item['day'] ?? ''));
                        $currentDay = date('j', time());
                        $item['msg'] = '本月' . $item['day'] . '号的';
                        if (!in_array($currentDay, $day)) {
                            $item['is_open'] = false;
                        }
                    }
                    if ($item['is_open'] == false) {
                        //判断是否在当日提现时间
                        if (($item['start_time'] != '00:00:00' && $item['end_time'] != '00:00:00')
                            || ($item['start_time'] == '00:00:00' && $item['end_time'] != '00:00:00')
                            || ($item['start_time'] != '00:00:00' && $item['end_time'] == '00:00:00')
                        ) {
                            $start = $item['start_time'];
                            $end = $item['end_time'];
                            $item['msg'] = "请在工作日{$item['msg']}{$start}至{$end}时间段內进行提现";
                        } else {
                            $item['msg'] = "请在{$item['msg']}时间进行提现";
                        }
                    } else {
                        $start = $item['start_time'];
                        $end = $item['end_time'];
                        //获取时间戳
                        $start_time = strtotime(date('Y-m-d', time()) . ' ' . $start);
                        $end_time = strtotime(date('Y-m-d', time()) . ' ' . $end);
                        //判断是否在当日提现时间
                        if ($item['start_time'] != $item['end_time']) {
                            $item['msg'] = "请在工作日{$item['msg']}{$start}至{$end}时间段內进行提现";
                        }else{
                            $item['msg'] = "请在工作日{$item['msg']}{$start}进行提现";
                        }
                        if (time() < $start_time || time() > $end_time) {
                            $item['is_open'] = false;
                        }
                        if($item['space'] > 0){
                            //在这个时间段用户是否有提现记录
                            $time = time(); // 获取当前时间
                            $last_time = ($time - $item['space'] * 3600) *1000; // 减去N小时
                            $t_where = [
                                ['uid', '=', $uid],
                                ['coin_type', '=', $item['coin_id']],
                                ['post_time', '>', $last_time]
                            ];
                            $t_info = (new FinanceWithdraw())->where($t_where)->field('coin_type,post_time')->find();
                            $t_info = !empty($t_info) ? $t_info->toArray() : [];
                            if(!empty($t_info)){
                                $item['is_open'] = false;
                                $item['msg'] = '在间隔' . $item['space'] . '小时内只允许提现一次，最近提现时间【' . formatTime($t_info['post_time']) . '】';
                            }
                        }
                    }
                });
            if (!empty($list)) {
                $withdraw_list = $list->toArray();
            }
            $result['withdraw']['status'] = $withdraw_status;
            $result['withdraw']['list'] = $withdraw_list;
        }

        return res()->success($result);
    }
}