<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/20
 * Time: 9:55
 */

namespace app\admin\service;

use app\admin\model\system\SystemAdmin;
use app\admin\model\system\SystemAdminLoginLog;
use app\admin\model\system\SystemRole;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use think\helper\Str;

class AdminService
{
    /**
     * 登录
     * @param $username
     * @param $password
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function login($username, $password)
    {
        $adminModel = new SystemAdmin();
        /** @var SystemAdmin $adminInfo */
        $adminInfo = $adminModel->where('username', $username)->find();
        if (empty($adminInfo)) {
            return res()->fail('账号或密码输入错误');
        }
        if (empty($adminInfo['password'])) {
            return res()->fail('登录密码未设置');
        }
        if (!passwordVerify($password, $adminInfo['password'])) {
            return res()->fail('账号或密码输入错误');
        }
        if ($adminInfo['status'] == 0) {
            return res()->fail('账号已禁用');
        }

        $role_id = $adminInfo['roles'];
        if ($role_id > 0) {
            $roleModel = new SystemRole();
            $status = $roleModel->getStatus($role_id);
            if (!$status) {
                return res()->fail('账号角色已禁用');
            }
        } else {
            return res()->fail('账号暂无角色');
        }

        $token = base64_encode(Str::random(32));

        //写入日志
        $logData = [
            'admin_id' => $adminInfo['id'],
            'username' => $username,
            'role_id' => $role_id,
            'login_ip' => request()->getRealIp(),
            'expire' => 12 * 60 * 60, //有效期时间(秒)
            'last_login_time' => $adminInfo['login_time'],
            'last_login_ip' => $adminInfo['login_ip'],
            'token' => $token,
        ];

        $data = [
            'login_ip' => request()->getRealIp(),
            'login_time' => msectime(),
        ];

        // 启动事务
        Db::startTrans();
        try {
            $log_id = (new SystemAdminLoginLog())->insertAuto($logData);
            if (!$log_id) {
                throw new AppException('写入管理员登录日志失败');
            }
            $result = $adminModel->where('id', $adminInfo['id'])->save($data);
            if (!$result) {
                throw new AppException('更新管理员登录信息失败');
            }

            Db::commit();
        } catch (\Exception $e) {
            setErrLog('登录提交事务异常', $e);
            // 回滚事务
            Db::rollback();
            return res()->fail('登录异常');
        }

        $admin = [];
        $admin['id'] = $adminInfo['id'];
        $admin['name'] = $adminInfo['username'];
        $admin['roles'] = $adminInfo['roles'];
        $admin['level'] = $adminInfo['level'];
        $admin['image'] = $adminInfo['image'];
        $admin['last_login_ip'] = $adminInfo['login_ip'];
        $admin['last_login_time'] = $adminInfo['login_time'];

        $service = new AdminTokenService();
        $service->setTokenInfo($token, $admin);
        request()->session()->set(config('admin.session.token_name', 'Authorization'), $token);
        return res()->attr('url', route('index'))->success(null, '登录成功');
    }

    /**
     * 退出登录
     * @param $token
     * @return CHttpResponse
     */
    public function logout($token)
    {
        $service = new AdminTokenService();
        $service->delToken($token);

        $data['active'] = 1;
        $where[] = ['token', '=', $token];
        (new SystemAdminLoginLog())->where($where)->save($data);

        return res()->success(null, '退出登录成功');
    }

    /**
     * 退出登录(角色对应)管理员
     * @param $role_id
     * @param $admin_id
     * @return CHttpResponse
     */
    public function logoutAdmin($role_id = null, $admin_id = null)
    {
        if ($admin_id) {
            $where = [
                'admin_id' => $admin_id,
                'active' => 0
            ];
        } else {
            $where = [
                'role_id' => $role_id,
                'active' => 0
            ];
        }
        $tokenArr = (new SystemAdminLoginLog())->where($where)->column('token');
        $service = new AdminTokenService();
        foreach ($tokenArr as $item) {
            $service->delToken($item);
        }
        $data['active'] = 2;
        $data['about'] = '角色禁用';
        $where[] = ['token', 'in', $tokenArr];
        (new SystemAdminLoginLog())->where($where)->save($data);
        return res()->success(null, '退出登录应管理员成功');
    }

    public function info($adminId)
    {
        $admin = (new SystemAdmin())->find($adminId);
        return $admin->hidden(['password']);
    }

    /**
     * 清除当前登录管理员的相关缓存
     * @param $adminId
     * @return CHttpResponse
     */
    public function cleanAdminCache($adminId)
    {
        $auth = new AdminAuthService;
        $auth->cleanAdminRule($adminId);
        return res()->success();
    }
}