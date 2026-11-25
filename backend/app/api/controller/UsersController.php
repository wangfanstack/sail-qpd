<?php


namespace app\api\controller;


use app\api\service\UsersService;
use app\common\service\ApiTokenService;
use DI\Attribute\Inject;

class UsersController extends BaseController
{
    #[Inject]
    protected UsersService $service;

    public function register() {
        $data = $this->request->postMore(['mobile','mobile_code','password','password_confirm','re_code','store_id']);
        $this->validate($data, 'User.add');

        $account = $data['mobile'];
        $code = $data['mobile_code'];
        // 根据账号类型校验验证码（手机号走短信，邮箱走邮件）
        if (\app\common\utils\AccountHelper::isEmail($account)) {
            /** @var \app\common\service\CHttpResponse $checkCode */
            $checkCode = emailSend($account)->checkCode($code);
            if ($checkCode->getCode() != 0) {
                $this->result($checkCode); // res()->fail('邮箱验证码验证不通过');
            }
            $reg = userReg()->invCode($data['re_code'])->uEmail($account);
        } else {
            $checkCode = mobileSms($account)->checkCode($code);
            if ($checkCode->getCode() != 0) {
                $this->result($checkCode); // res()->fail('手机验证码验证不通过');
            }
            $reg = userReg()->invCode($data['re_code'])->uMobile($account);
        }

        $result = $reg->put($data['password'], null);
        $this->result($result);
    }

    public function userInfo() {
        $result = $this->service->getUsersInfo($this->userId);
        $this->result($result);
    }

    public function userEdit() {
        $data = $this->request->postMore(['head_img','nick_name','mobile','code']);
        $result = $this->service->userEdit($this->userId,$data);
        $this->result($result);
    }

    public function setSafePassword(){
        $data = $this->request->postMore(['code','type','newPwd','oldPwd']);
        list($newPwd,$oldPwd,$type,$code) = $this->request->postMore([
            ['newPwd', ''],
            ['oldPwd', ''],
            ['type', ''],
            ['code', ''],
        ], true);
        $result = $this->service->setSavePassword($this->userId, $newPwd, $oldPwd , $type, $code);
        $this->result($result);
    }

    public function editPassword(ApiTokenService $apiTokenService){
        list($newPwd,$newPwdConfirm,$oldPwd) = $this->request->postMore([
            ['new_password', ''],
            ['new_password_confirm', ''],
            ['old_password', '']
        ], true);
        $check_data = [];
        $check_data['password'] = $newPwd;
        $check_data['password_confirm'] = $newPwdConfirm;
        $this->validate($check_data, 'User.edit_password');
        $result = $this->service->editPassword($this->userId, $oldPwd, $newPwd,$apiTokenService,$this->request);
        $this->result($result);
    }

    public function forgetPassword(ApiTokenService $apiTokenService){
        list($newPwd,$newPwdConfirm,$code,$account) = $this->request->postMore([
            ['new_password', ''],
            ['new_password_confirm', ''],
            ['code', ''],
            ['account', ''],
        ], true);
        $check_data = [];
        $check_data['account'] = $account;
        $check_data['mobile_code'] = $code;
        $check_data['password'] = $newPwd;
        $check_data['password_confirm'] = $newPwdConfirm;
        $this->validate($check_data, 'app\api\validate\User.forget_password');
        $result = $this->service->forgetPassword($account, $newPwd, $code,$apiTokenService,$this->request);
        $this->result($result);
    }

    public function bind(){
        $data = $this->request->postMore(['re_code']);
        $this->validate($data, 'User.bind');

        // 校验：分销员不可更换邀请人
        $user = (new \app\common\model\Users())->find($this->userId);
        if ($user && $user['is_distributor'] == 1) {
            return res()->fail('您已是分销员，无法更换邀请人');
        }

        $result = userReg()->invCode($data['re_code'])->bind($this->userId);
        $this->result($result);
    }

    public function myTotal()
    {
        $result = $this->service->getMyTotal($this->userId);
        $this->result($result);
    }

    public function myDirect()
    {
        list($uid, $page, $limit) = $this->request->getMore([
            ['uid', ''],
            ['page', 1],
            ['limit', 10],
        ], true);
        if(empty($uid)){
            $uid = $this->userId;
        }
        $result = $this->service->getDirect($uid, (int)$page, (int)$limit);
        $this->result($result);
    }
}