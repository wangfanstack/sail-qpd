<?php


namespace app\api\service\user;

use app\api\model\Stores;
use app\api\model\user\UserSignQualification;
use app\api\model\Users;
use app\common\model\user\UserSignRecords;

class SignQualificationService
{
    protected $model;
    public function __construct()
    {
        $this->model = new UserSignQualification();
    }

    public function getSignInfo($uid)
    {
        $where = [
            ['uid', '=', $uid],
        ];
        $info = $this->model->where($where)->find();
        $status = -1;
        if($info) {
            $start = new \DateTime($info['start_date']);
            $end = new \DateTime($info['end_date']);
            $interval = $start->diff($end);
            $reData['currentDays'] = $info['sign_times'];
            $reData['totalDays'] = $interval->days + 1;
            $reData['totalIncome'] = $info['reward'] * $info['sign_times'];
            if($info['status'] == 2 || $info['end_date'] < date('Y-m-d')){
                $status = 2;
            }elseif($info['sign_last_date'] == date('Y-m-d')){
                $status = 1;
            }elseif($info['start_date'] <= date('Y-m-d')){
                $status = 0;
            }
        }else{
            $reData['currentDays'] = 0;  //当前签到天数
            $reData['totalDays'] = 0; //总签到天数
            $reData['totalIncome'] = 0 ;//累计签到收入
        }
        $reData['status'] = $status; //-1未有资格，0今日未签到，1今日已签到，2已结束
        //所属门店信息
        $store_id = (new Users())->where('id', $uid)->value('store_id');
        if($store_id == 0){ //未关联门店
            $reData['signNum'] = 0; //所属门店剩余的签到名额
        }else{
            $sInfo = (new Stores())->where('id',$store_id)->find();
            $has = (new UserSignQualification())->getStoreSignNum($store_id);
            $reData['signNum'] = $sInfo['sign_quota'] - $has;
        }
        return res()->success($reData);
    }

    //获取签到记录
    public function getSignRecord($uid, $page, $limit)
    {
        //签到记录
        $rModel = new UserSignRecords();
        $list = $rModel->where('uid', $uid)
            ->page($page, $limit)->order('id desc')->select();
        $nList = array();
        foreach ($list as $item){
            $nItem['signDate'] = $item['sign_date'];
            $nItem['signTime'] = substr((string)($item['sign_time'] ?? ''), 11);
            $nItem['income'] = $item['amount'];
            $nList[] = $nItem;
        }
        return res()->success($nList);
    }

    //获取签到二维码
    public function getSignQrcode($uid)
    {
        $result = (new \app\common\service\user\SignQualificationService())->generateSignQrcode($uid);
        if($result['success']){
            $result['expire_time'] = formatTime($result['expire_time']);
            return res()->success($result, '获取成功');
        }
        return res()->fail($result['message']);
    }

    //验证签到二维码
    public function checkSignQrcode($store_uid, $qrcode)
    {
        //查询门店信息
        $sModel = new Stores();
        $sInfo = $sModel->where('uid', $store_uid)->where('active', 1)->find();
        if(empty($sInfo)){
            return res()->fail('当前门店状态异常');
        }
        $result = (new \app\common\service\user\SignQualificationService())->verifySignQrcode($qrcode, $sInfo['id']);
        if($result['success']){
            return res()->success($result, '签到成功');
        }
        return res()->fail($result['message']);
    }
}