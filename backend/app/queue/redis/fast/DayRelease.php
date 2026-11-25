<?php


namespace app\queue\redis\fast;

use app\admin\model\user\UserAccount;
use app\admin\service\system\SettingService;
use app\common\exceptions\AppException;
use app\common\model\finance\FinanceEarnings;
use app\common\model\user\UserRelation;
use support\Log;
use think\facade\Db;

class DayRelease
{
    public function startRelease()
    {
        $release_arr = sysConfig('release');
        $release_day = $release_arr['release_day'];
        $has_release_day = $release_arr['has_release_day'];
        $entry_use_per = $release_arr['entry_use_per'];

        //判断当前是周几
        $day = date('w');
        if($day == 1){ //星期一重新累计
            $has_release_day = 1;
        }else {
            if ($release_day <= $has_release_day) {
                //本周释放天数已达标
                setErrLog('本周积分释放天数已达标');
                return true;
            }
            $has_release_day++;
        }
        //更新释放天数
        $data['has_release_day'] = $has_release_day;
        (new SettingService())->saveConfig($data);
        //静态释放
        $where = [
            ['coin_id','=', 3],
            ['amount','>', 0]
        ];
        $ua_list = (new UserAccount())->withJoin(['user'])->where($where)->order(['create_time'=>'asc'])->select();
        foreach ($ua_list as $key=>$item){
            $uid = $item['uid'];
            $amount = floatval($item['amount']);
            $num = 4;
            $release_per = 0;
            while ($num > 0){
                $limit = $release_arr['limit'.$num];
                if($amount >= $limit){
                    $release_per = $release_arr['release_per'.$num];
                    break;
                }
                $num--;
            }
            $bonus = $amount * $release_per / 100;
            $bonus = bcadd($bonus, 0, 2);
            $other = $amount .'*'. ($release_per / 100);
            self::inReleaseBonus($bonus, $bonus, $other, 0, $entry_use_per, 0, $uid, $uid, $item['username'], 5);
        }
        self::accelerateRelease(); //加速
        return true;
    }

    public function accelerateRelease()
    {
        $r_model = new UserRelation();
        $e_model = new FinanceEarnings();
        $release_arr = sysConfig('release');
        $entry_use_per = $release_arr['entry_use_per'];
        $where = [
            ['class','=', 5],
            ['active','=', 2]
        ];
        $e_list = (new FinanceEarnings())->where($where)->order(['create_time'=>'asc'])->select();
        foreach ($e_list as $item){
            $amount = floatval($item['finish']);
            $from_id = $item['id'];
            //更新已结算加速
            $data['active'] = 1;
            $e_model->where('id', $from_id)->save($data);

            $from_uid = $item['uid'];
            $ur_info = $r_model->where('uid', $from_uid)->find();
            if(!$ur_info){
                setErrLog('无效用户_'.$from_uid.'_'.$from_id);
                continue;
            }
            //直推加速
            $uid = $ur_info['referral_id'];
            if(!$uid){
                setErrLog('无推荐人_'.$from_uid.'_'.$from_id);
                continue; //无推荐人
            }
            $username = $ur_info['referral_name'];
            $ur_info1 = $r_model->where('uid', $uid)->find();
            if(!$ur_info1){
                setErrLog('无效推荐人_'.$uid.'_'.$from_id);
                continue;
            }
            if($ur_info1['re_act_num'] >= 3){
                $direct_speed_per = $release_arr['direct_speed_per3'];
            }elseif($ur_info1['re_act_num'] = 2){
                $direct_speed_per = $release_arr['direct_speed_per2'];
            }elseif($ur_info1['re_act_num'] = 1){
                $direct_speed_per = $release_arr['direct_speed_per1'];
            }else{
                $direct_speed_per = 0;
            }
            if($direct_speed_per > 0){
                $balance = account($uid)->coinId(3)->balance();
                $balance = bcadd($balance, 0, 2);
                $bonus = $amount * $direct_speed_per / 100;
                $bonus = bcadd($bonus, 0, 2);
                $other = $amount .'*'. ($direct_speed_per / 100);
                $top_fire = 0;
                $finish = $bonus;
                if($bonus > $balance){
                    $top_fire = bcsub($bonus, $balance, 2);
                    $finish = $balance;
                    $other .= '-'.$top_fire;
                }
                self::inReleaseBonus($bonus, $finish, $other, $top_fire, $entry_use_per, $from_id, $from_uid, $uid, $username, 6);
            }
            //间推加速
            $uid = $ur_info1['referral_id'];
            if(!$uid){
                setErrLog('无间推人_'.$from_uid.'_'.$from_id);
                continue; //无间推人
            }
            $username = $ur_info1['referral_name'];
            $ur_info2 = $r_model->where('uid', $uid)->find();
            if(!$ur_info2){
                setErrLog('无效间推人_'.$uid.'_'.$from_id);
                continue;
            }
            if($ur_info2['re_act_num'] >= 3){
                $indirect_speed_per = $release_arr['indirect_speed_per3'];
            }elseif($ur_info2['re_act_num'] = 2){
                $indirect_speed_per = $release_arr['indirect_speed_per2'];
            }elseif($ur_info2['re_act_num'] = 1){
                $indirect_speed_per = $release_arr['indirect_speed_per1'];
            }else{
                $indirect_speed_per = 0;
            }
            if($indirect_speed_per > 0){
                $balance = account($uid)->coinId(3)->balance();
                $balance = bcadd($balance, 0, 2);
                $bonus = $amount * $indirect_speed_per / 100;
                $bonus = bcadd($bonus, 0, 2);
                $other = $amount .'*'. ($indirect_speed_per / 100);
                $top_fire = 0;
                $finish = $bonus;
                if($bonus > $balance){
                    $top_fire = bcsub($bonus, $balance, 2);
                    $finish = $balance;
                    $other .= '-'.$top_fire;
                }
                self::inReleaseBonus($bonus, $finish, $other, $top_fire, $entry_use_per, $from_id, $from_uid, $uid, $username, 6);
            }
        }
    }

    /**
     * 释放写入数据
     * @param $bonus
     * @param $finish
     * @param $other
     * @param $top_fire
     * @param $entry_use_per
     * @param $from_id
     * @param $from_uid
     * @param $uid
     * @param $username
     * @param $class
     * @return void
     */
    private function inReleaseBonus($bonus, $finish, $other, $top_fire, $entry_use_per, $from_id, $from_uid, $uid, $username, $class)
    {
        $typeArr = arrConfig()->getParam('bonus_flow_id');
        $inBonus1 = $finish * $entry_use_per / 100; //入账消费积分
        $inBonus2 = $finish - $inBonus1; //入账余额
        $about = '奖励积分释放';
        $type_code_out = 'releasePoint';
        if ($class == 6) {
            $about = '奖励积分代持加速释放';
            $type_code_out = 'releaseProxy';
        }
        if ($finish > 0) {
            $active = $class == 5 ? 2 : 1;
        } else {
            $active = 1;
        }
        //写入释放记录
        $e_data = [
            'uid' => $uid,
            'username' => $username,
            'coin_id' => 3,
            'class' => $class,
            'ex_type' => 0,
            'amount' => $bonus,
            'top_fire' => $top_fire,
            'rate' => 1,
            'finish' => $finish,
            'about' => $about,
            'other' => $other,
            'from_id' => $from_id ?? 0,
            'from_uid' => $from_uid ?? 0,
            'active' => $active,
            'create_time' => msectime(),
            'pass_time' => msectime()
        ];
        $e_model = new FinanceEarnings();
        Db::startTrans();
        try {
            $re_id = $e_model->insertAuto($e_data);
            if (!$re_id) {
                throw new AppException($about . '写入记录失败');
            }
            if ($finish > 0) {
                //出账奖励积分
                account($uid)->typeCode($type_code_out)->coinId(3)->fromId($from_id)->about($about)
                    ->dec(true)->send($finish);
                //入账消费积分
                $type_code = $typeArr[$class] ?? '';
                account($uid)->typeCode($type_code)->coinId(2)->fromId($re_id)->about($about)->send($inBonus1);
                account($uid)->typeCode($type_code)->coinId(1)->fromId($re_id)->about($about)->send($inBonus2);
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            Log::error($exception->getMessage(), $e_data);
            setErrLog($exception);
        }
    }
}