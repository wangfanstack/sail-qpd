<?php

namespace app\api\service;

use app\api\model\Region;
use app\api\model\Shop;
use app\common\model\Users;
use app\common\service\SMSService;

class ShopService
{
    /**
     * 商铺模型
     * 显式声明属性：PHP 8.2+ 对未声明属性赋值会触发 Deprecated，
     * error_reporting=E_ALL 时会被转成 ErrorException 导致接口 500。
     * @var Shop
     */
    protected $model;

    public function __construct()
    {
        $this->model = new Shop();
    }
    public function shopJoin($uid,$data){
        $data['uid'] = $uid;
        $where = [
            ['id', '=', $uid],
            ['status', '=', 1]
        ];
        $user_model = new Users();
        $u_info = $user_model->where($where)->find();
        if (!$u_info) {
            return res()->fail('用户不存在');
        }
        $mobile = $data['mobile'];//手机号码
        $mobile_code = $data['mobile_code'];//手机验证码
        unset($data['mobile_code']);
        //验证手机号
        $smsService = new SMSService($mobile);
        $checkCode = $smsService->checkCode($mobile_code);//验证 短信 验证码
        if ($checkCode->getCode() != 0){
            return $checkCode;
        }

        //查询当前用户是否有在申请的记录
        $f_where = [];
        $f_where[] = ['uid', '=', $uid];
        $s_info = $this->model->where($f_where)->find();
        if (isset($s_info)) {
            return res()->fail('商家信息已存在');
        }

        //检查手机号是否被占用
        $m_where = [];
        $m_where[] = ['mobile', '=', $mobile];
        $count = $this->model->where($m_where)->count();
        if ($count > 0){
            return res()->fail('手机号已被占用');
        }

        $id = $this->model->insertAuto($data);
        if (!$id) {
            return res()->fail('商家入驻失败');
        }
        return res()->success(null,'成功');
    }

    public function shop_reapply($uid,$data){
        $where = [
            ['id', '=', $uid],
            ['status', '=', 1]
        ];
        $user_model = new Users();
        $u_info = $user_model->where($where)->find();
        if (!$u_info) {
            return res()->fail('用户不存在');
        }
        $mobile = $data['mobile'];//手机号码
        $mobile_code = $data['mobile_code'];//手机验证码
        unset($data['mobile_code']);
        //验证手机号
        $smsService = new SMSService($mobile);
        $checkCode = $smsService->checkCode($mobile_code);//验证 短信 验证码
        if ($checkCode->getCode() != 0){
            return $checkCode;
        }

        //查询当前用户是否有在申请的记录
        $f_where = [];
        $f_where[] = ['uid', '=', $uid];
        $s_info = $this->model->where($f_where)->find();
        if (!isset($s_info)) {
            return res()->fail('还未申请成为商家');
        }
        $status = $s_info['status'];
        switch ($status) {
            case 0:
                return res()->fail('还未审核不允许修改');
            case 1:
                return res()->fail('已通过审核不允许修改');
            case 3:
                return res()->fail('已禁用商家不允许修改');
            default:
        }
        $data['status'] = 0;
        //检查手机号是否被占用
        $m_where = [];
        $m_where[] = ['mobile', '=', $mobile];
        $m_where[] = ['uid', '<>', $uid];
        $count = $this->model->where($m_where)->count();
        if ($count > 0){
            return res()->fail('手机号已被占用');
        }

        $re = $this->model->where(['uid'=>$uid, 'id'=>$s_info['id']])->save($data);
        if (!$re) {
            return res()->fail('商家信息修改失败');
        }
        return res()->success(null,'成功');
    }

    public function getApplyInfo($uid){
        $f_where = [];
        $f_where[] = ['uid', '=', $uid];
        $s_info = $this->model->where($f_where)->find();
        $region = new Region();
        $s_info['area_arr'] = $region->getAreaName($s_info['area']);
        return res()->success($s_info,'成功');
    }

    public function getClassInfo($uid){
        $arrConfig = arrConfig()->getParams(['shop_class']);
        return res()->success($arrConfig['shop_class'],'成功');
    }
}