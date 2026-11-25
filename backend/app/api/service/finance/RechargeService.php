<?php

namespace app\api\service\finance;

use app\api\model\finance\FinanceRecharge;
use app\api\model\system\SystemCoin;
use app\api\model\system\SystemConfigRecharge;
use app\api\model\system\SystemRate;
use app\api\model\Users;
use support\Log;

class RechargeService
{
    public function page()
    {
        try {
            $cash_list = arrConfig()->getParam('cash_recharge');
            $list = [];
            if($cash_list){
                $info = [];
                foreach ($cash_list as $key => $item) {
                    $info['recharge'] = $key;
                    $list[] = $info;
                }
            }
            return res()->success($list,'ok');
        } catch (\Exception $ex){
            Log::error($ex);
            return res()->fail('操作异常');
        }
    }

    public function list($uid, $get){
        try {
            $rechargeModel = new FinanceRecharge();
            $where = [
                ['uid','=', $uid]
            ];
            if ($get['type'] != '') {
                $where[] = ['type','=', $get['type']];
            }
            if ($get['coin_id'] != '') {
                $where[] = ['coin_type','=', $get['coin_id']];
            }
            $recharge_type = arrConfig()->getParam('recharge_type');
            $active_name = [0=>'待上传', 1=>'待审核', 2=>'充值成功', 3=>'充值失败'];
            $list = $rechargeModel->where($where)->page($get['page'], $get['limit'])->order('create_time => desc')->select();
            foreach ($list as $k => $v) {
                $list[$k]['type_name'] = $recharge_type[$v['type']] ?? '';
                $list[$k]['active_name'] = $active_name[$v['active']];
            }
            return res()->success($list,'ok');
        } catch (\Exception $ex){
            Log::error($ex);
            return res()->fail('操作异常');
        }
    }

    public function add($uid, $post)
    {
        try {
            $type = $post['type'];
            $coin_id = $post['coin_id'];
            $amount = $post['amount'];
            $userModel = new Users();
            $rechargeModel = new FinanceRecharge();
            $configRecordModel = new SystemConfigRecharge();
            $rateModel = new SystemRate();
            $coinModel = new SystemCoin();
            $u_info = $userModel->where(['id'=>$uid])->find();
            if (empty($u_info)) {
                return res()->fail('用户不存在');
            }
            $coin_info = $coinModel->where(['id'=>$coin_id,'status'=>1])->find();
            if (!$coin_info) {
                return res()->fail('币种不存在');
            }
            $config_info = $configRecordModel->where(['type'=>$type,'coin_id'=>$coin_id,'status'=>1])->find();
            if (!$config_info) {
                return res()->fail('充值未开启');
            }
            $rate_info = $rateModel->where(['f_coin_id'=>99, 't_coin_id'=>$coin_id])->find();
            if (!$rate_info) {
                return res()->fail('充值未开启');
            }
            $fee_min = $config_info['recharge_fee_min'];
            $rate = $rate_info['rate'];
            $fee = mul($amount, $config_info['recharge_fee'], 2);
            if ($fee < $fee_min) {
                $fee = $fee_min;
            }
            $money = sub($post['amount'], $fee, 2);
            $finish = mul($money, $rate, $coin_info['places']);
            $order_sn = createOrderSn();
            $identifier = randomString(8, 2);
            //添加充值记录
            $data = [];
            $data['uid'] = $uid;
            $data['username'] = $u_info['username'];
            $data['order_sn'] = $order_sn;
            $data['amount'] = $post['amount'];
            $data['money'] = $money;
            $data['type'] = $type;
            $data['coin_type'] = $coin_id;
            $data['fee'] = $fee;
            $data['rate'] = $rate;
            $data['finish'] = $finish;
            $data['identifier'] = $identifier;
            $data['create_time'] = msectime();
            $re = $rechargeModel->insert($data);
            if (!$re) {
                return res()->fail('生成充值记录失败');
            }
            return res()->success(['order_sn'=>$order_sn, 'identifier'=>$identifier],'操作成功');
        }catch (\Exception $ex) {
            Log::error($ex);
            return res()->fail('操作异常');
        }
    }
}