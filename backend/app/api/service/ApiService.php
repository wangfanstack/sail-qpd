<?php


namespace app\api\service;

use app\api\model\Users;
use app\common\exceptions\AppException;
use app\common\model\user\UserLoginLog;
use app\common\service\ApiTokenService;
use support\Log;
use think\facade\Db;
use think\helper\Str;

class ApiService
{
    public function login($username, $password)
    {
        $userModel = new Users();
        /** @var Users $userInfo */
        $userInfo = $userModel->where('username|mobile|email', $username)->find();
        if (empty($userInfo)) {
            return res()->fail('账号或密码输入错误');
        }
        if (empty($userInfo['password'])) {
            return res()->fail('登录密码未设置');
        }
        if (!passwordVerify($password, $userInfo['password'])) {
            return res()->fail('账号或密码输入错误');
        }
        if ($userInfo['status'] == 0) {
            return res()->fail('账号已禁用');
        }
        $token = base64_encode(Str::random(32));
        //写入登录记录
        $logData = [
            'login_id' => $userInfo['id'],
            'login_code' => $username,
            'login_ip' => request()->getRealIp(),
            'expire' => 12 * 60 * 60, //有效期时间(秒)
            'last_login_time' => $userInfo['login_time'],
            'last_login_ip' => $userInfo['login_ip'],
            'token' => $token,
        ];
        $data = [
            'login_ip' => request()->getRealIp(),
            'login_time' => msectime(),
        ];
        try {
            Db::transaction(function () use ($userInfo, $logData, $data, $userModel) {
                $log_id = (new UserLoginLog())->insertAuto($logData);
                if (!$log_id) {
                    throw new AppException('写入用户登录日志失败');
                }
                $result = $userModel->where('id', $userInfo['id'])->save($data);
                if (!$result) {
                    throw new AppException('更新用户登录信息失败');
                }
            });
        } catch (\Throwable $e) {
            Log::error('登录提交事务异常');
            Log::error($e->getMessage());
            return res()->fail('登录异常');
        }
        $users = array(
            'id' => $userInfo['id'],
            'username' => $userInfo['username'],
            'mobile' => $userInfo['mobile'],
            'email' => $userInfo['email'],
            'nick_name' => $userInfo['nick_name'],
            'token' => $token,
            'store_id' => $userInfo['store_id'],
            'im_status' => $userInfo['im_status'],
            'expire' => $logData['expire'],
            'last_login_ip' => $logData['last_login_ip'],
            'last_login_time' => formatTime($logData['last_login_time'])
        );
        (new ApiTokenService())->setTokenInfo($token, $users);
        // 清除踢出标记，允许用户重新登录
        (new ApiTokenService())->clearKickedFlag($userInfo['id']);
        return res()->cookie('Authorization', $token)->success($users, '登录成功');
    }

    public function logout($token)
    {
        (new ApiTokenService())->delToken($token);

        $data['active'] = 1;
        $where[] = ['token', '=', $token];
        (new UserLoginLog())->where($where)->save($data);

        return res()->success(null, '退出登录成功');
    }
}