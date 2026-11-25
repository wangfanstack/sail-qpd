<?php


namespace app\api\service\finance;

use app\api\model\finance\FinanceTransfer;
use app\api\model\system\SystemCoin;
use app\api\model\system\SystemConfigTransfer;
use app\api\model\Users;
use app\common\exceptions\AppException;
use app\common\service\distributor\FundsGateService;
use support\Log;
use think\facade\Db;

class TransferService
{
    /**
     * Notes:转账记录列表
     * @param $uid
     * @param $coin_id
     * @param $start_time
     * @param $end_time
     * @param $page
     * @param $limit
     * @return \app\common\service\CHttpResponse
     */
    public function transferList($uid,$coin_id,$start_time,$end_time,$page,$limit)
    {
        try {
            $TransferModel = new FinanceTransfer();
            $list        = $TransferModel->transferList($uid, $coin_id, $start_time, $end_time, $page, $limit);
            if($list){
                foreach ($list as $key => $item) {
                    $item['amount'] = floatval($item['amount']);
                    $item['fee'] = floatval($item['fee']);
                    $item['finish'] = floatval($item['finish']);
                    $list[$key] = $item;
                }
            }
            return res()->success($list,'获取成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }


    /**
     * Notes:用户间的内部转账
     * @param $uid
     * @param $username
     * @param $to_username
     * @param $coin_id
     * @param $amount
     * @param $safe_pwd
     * @return \app\common\service\CHttpResponse
     */
    public function transferSend($uid,$username,$to_username,$coin_id,$amount,$safe_pwd)
    {
        try {
            if(empty($to_username)){
                return res()->fail('请输入对方手机号');
            }
            if(empty($amount) || $amount < 0){
                return res()->fail('转账金额不能为空');
            }
            if(empty($coin_id)){
                return res()->fail('无效操作');
            }
            if(empty($safe_pwd)){
                return res()->fail('交易密码不能为空');
            }
            $usersModel = new Users();
            // 校验收款用户
            $u_info = $usersModel->where('username|mobile|email',$to_username)->find();
            if(empty($u_info)){
                return res()->fail('对方用户不存在');
            }
            if($u_info['status'] == 0){
                return res()->fail('对方用户账户已被冻结');
            }
            if($u_info['id'] == $uid){
                return res()->fail('不能转账给自己');
            }
            $self_u_info = $usersModel->where('id',$uid)->find();
            if(empty($self_u_info['safe_password'])){
                return res()->fail('请到账户中心设置交易密码');
            }
            // 校验交易密码
            if (!passwordVerify($safe_pwd, $self_u_info['safe_password'])) {
                return res()->fail('交易密码不正确');
            }
            // 资金操作准入（2026-10-16，方案 D1/D5）：仅拦截"升级中"的 0 元分销员
            //（0 元已签、已购礼包落位 level_v>=1 但尚未成为正式分销员）——升级中不允许转账；
            // 0 元未购礼包 / A 清零未注册 / 普通注册会员 / 正式分销员 转账行为不变。
            // 顺序说明：置于交易密码校验之后，先验凭证再判业务规则。
            $transferBlockReason = FundsGateService::blockReason((int)$uid, '转账');
            if ($transferBlockReason !== '') {
                return res()->fail($transferBlockReason);
            }
            // 获取币种参数
            $SystemConfigTransferModel = new SystemConfigTransfer();
            $coin_config = $SystemConfigTransferModel->transferConfig($coin_id);
            if (empty($coin_config)) {
                return res()->fail('无效操作');
            }
            if ($coin_config['status'] == 0) {
                //功能未启用
                return res()->fail('功能未启用');
            }

            // 金额限制
            if ($amount < $coin_config['trans_min']) {
                return res()->fail('转账金额小于单笔最低');
            }
            if ($amount > $coin_config['trans_max']) {
                return res()->fail('转账金额大于单笔最高');
            }
            // 整数倍
            if ($coin_config['trans_bei'] > 0) {
                if (bcmod($amount, $coin_config['trans_bei'], 2) > 0) {
                    return res()->fail('请输入转账倍数的整数倍');
                }
            }
            $coin_model = new SystemCoin();
            $accountInfo = $coin_model->where('id',$coin_id)->find();
            $places = $accountInfo['places'] ?? 4;
            // 校验最低手续费
            $fee = mul($amount, $coin_config['trans_fee'], $places ?? 2); // 手续费
            if ($coin_config['trans_fee_min'] > $fee) {
                $fee = $coin_config['trans_fee_min'];
            }
            $fee = mul($fee, 1, $places); // 实际手续费

            // 校验余额
            // 对应币种下用户的账户余额
            $balance = account($uid)->coinId($coin_id)->balance();
            $toAmount = add($amount , $fee,$places); // 转账金额+手续费
            if ($toAmount > $balance) {
                return res()->fail('账户余额不足');
            }

            //校验与用户上一笔订单是否超过转账间隔时间
            $exp_time = $coin_config['space'] * 60 * 60 * 1000;
            $now = msectime();
            $FinanceTransferModel = new FinanceTransfer();
            $trans_time = $FinanceTransferModel->getUserLastTrans($uid,$coin_id);//获取用户最后一笔订单
            if($now < ($trans_time + $exp_time) ){
                $time = div((($trans_time + $exp_time) - $now),(60 * 1000),0);
                $msg = '转账过于频繁，请在'.$time.'分钟后再试';
                return res()->fail($msg);
            }
            $to_uid = $u_info['id'];
            $to_username = $u_info['username'];
            //组装插入数据
            $add_data = [
                'uid' => $uid,
                'username' => $username,
                'to_uid' => $to_uid,
                'to_username' => $to_username,
                'coin_id' => $coin_id,
                'amount' => $amount,
                'fee' => $fee,
                'finish' => $amount,
                'create_time' => msectime()
            ];

            try {
                Db::transaction(function () use ($uid, $coin_id, $amount, $fee, $to_uid, $FinanceTransferModel, $add_data) {
                    // 写入转账记录
                    $transferId = $FinanceTransferModel->insertGetId($add_data);
                    if (!$transferId) {
                        setErrLog(' rollback 写入转账记录失败');
                        throw new AppException('转账操作失败');
                    }
                    //出账操作
                    $type_code = 'transferOut';//给他人转账出账
                    $about = '用户间的内部转账-转出';
                    account($uid)->typeCode($type_code)->coinId($coin_id)->fromId($transferId)->fromUid($to_uid)->about($about)->dec(true)->send($amount);
                    if($fee > 0){
                        $fee_about = '用户间的内部转账-转出扣除手续费';
                        account($uid)->typeCode($type_code)->coinId($coin_id)->fromId($transferId)->isFee(1)->fromUid($to_uid)->about($fee_about)->dec(true)->send($fee);
                    }
                    //入账
                    $to_type_code = 'transferIn';//他人转账入账
                    $to_about = '用户间的内部转账-转入';
                    account($to_uid)->typeCode($to_type_code)->coinId($coin_id)->fromId($transferId)->fromUid($uid)->about($to_about)->send($amount);
                });
            } catch (\Throwable $e) {
                setErrLog(' rollback 操作异常', $e);
                return res()->fail('操作失败');
            }
            return res()->success(null,'转账成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }


}