<?php


namespace app\api\service\user;

use app\api\model\Region;
use app\api\model\user\UserAddress;
use app\common\exceptions\AppException;
use app\common\model\Users;
use think\facade\Db;

class AddressService
{
    /**
     * @var UserAddress
     */
    protected $model;

    public function __construct()
    {
        $this->model = new UserAddress();
    }

    public function getList(int $uid, $page = 1, $limit=20){
        $where = [
            ['uid', '=', $uid],
        ];
        $list = $this->model->where($where)->page($page, $limit)->select();
        // 手机号/邮箱统一取自用户主表（冗余副本已删除，不再 JOIN 以免泄露用户密码等字段）
        $user = (new Users())->where('id', $uid)->field('mobile,email')->find();
        $mobile = $user['mobile'] ?? '';
        $email = $user['email'] ?? '';
        $region = new Region();
        foreach ($list as &$item){
            $item['area_name'] = $region->getAreaNameStr($item['shipping_area']);
            $item['mobile'] = $mobile;
            $item['email'] = $email;
        }
        return res()->success($list);
    }

    public function getInfo(int $uid, $id){
        $where = [
            ['uid', '=', $uid],
            ['id', '=', $id],
        ];
        $info = $this->model->where($where)->find();
        if(!$info) {
            return res()->fail('地址信息不存在');
        }
        $region = new Region();
        $info['area_arr'] = $region->getAreaName($info['shipping_area']);
        $info['area_name'] = $region->getAreaNameStr($info['shipping_area']);
        // 手机号/邮箱统一取自用户主表（冗余副本已删除，不再 JOIN 以免泄露用户密码等字段）
        $user = (new Users())->where('id', $uid)->field('mobile,email')->find();
        $info['mobile'] = $user['mobile'] ?? '';
        $info['email'] = $user['email'] ?? '';
        return res()->success($info);
    }

    public function addAddress($uid, $data)
    {
        try {
            $user_model = new Users();
            $where = [
                ['id', '=', $uid],
                ['status', '=', 1]
            ];
            $u_info = $user_model->where($where)->find();
            if (!$u_info) {
                return res()->fail('用户不存在');
            }
            $data['uid'] = $u_info['id'];
            $data['username'] = $u_info['username'];

            //查询用户是否存在默认地址，如存在且当前新地址设置为默认则把旧地址默认取消
            $a_info = $this->model->where(['uid'=>$uid])->order(['is_default'=>'desc'])->find();
            $is_default = $a_info['is_default'] ?? 0;
            $data['is_default'] = $is_default == 0 ? 1 : 0;//如果没有默认地址，强制设置第一条为默认

            try {
                Db::transaction(function () use ($data, $is_default, $a_info) {
                    if ($is_default == 1 && $data['is_default'] == 1) {//将旧默认地址取消
                        $res = $a_info->where(['id'=>$a_info['id']])->save(['is_default'=>0]);
                        if (!$res) {
                            throw new AppException('将旧默认地址取消默认设置失败');
                        }
                    }
                    $id = $this->model->insertAuto($data);
                    if (!$id) {
                        throw new AppException('添加收货地址失败');
                    }
                });
            } catch (\Throwable $exception) {
                setErrLog($exception);
                return res()->fail('添加收货地址异常');
            }
            return res()->success(null, '添加收货地址成功');
        } catch (\Exception $ex){
            return res()->fail('操作异常');
        }
    }

    public function editAddress($uid, $data)
    {
        try {
            $id = $data['id'];
            unset($data['id']);

            //查询用户是否存在默认地址，如存在且当前新地址设置为默认则把旧地址默认取消
            $t_where = [
                ['uid', '=', $uid],
                ['id', '<>', $id]
            ];
            $a_info = $this->model->where($t_where)->order(['is_default'=>'desc'])->find();
            $is_default = $a_info['is_default'] ?? 0;
            $data['is_default'] = $is_default == 0 ? 1 : $data['is_default'];//如果没有默认地址，强制设置当前记录为默认

            try {
                Db::transaction(function () use ($data, $is_default, $a_info, $uid, $id) {
                    if ($is_default == 1 && $data['is_default'] == 1) {//将旧默认地址取消
                        $res = $a_info->where(['id'=>$a_info['id']])->save(['is_default'=>0]);
                        if (!$res) {
                            throw new AppException('将旧默认地址取消默认设置失败');
                        }
                    }
                    $re = $this->model->where(['uid'=>$uid, 'id'=>$id])->save($data);
                    if (!$re) {
                        throw new AppException('更改收货地址信息失败');
                    }
                });
            } catch (\Throwable $exception) {
                setErrLog($exception);
                return res()->fail('更改收货地址异常');
            }
            return res()->success(null, '更改收货地址信息成功');
        } catch (\Exception $ex){
            return res()->fail('操作异常');
        }
    }

    public function delAddress($uid, $id)
    {
        try {
            $t_where = [
                ['uid', '=', $uid],
                ['id', '=', $id]
            ];
            $t_info = $this->model->where($t_where)->find();
            if (!$t_info) {
                throw new AppException('地址信息不存在');
            }
            //查询用户是否存在默认地址，如不存在且当前删除的地址为默认则设置第1条为默认
            $is_default = 0;
            $a_info = [];
            if($t_info['is_default'] == 1) {
                $a_where = [
                    ['uid', '=', $uid],
                    ['id', '<>', $id]
                ];
                $a_info = $this->model->where($a_where)->order(['is_default' => 'desc', 'create_time' => 'asc'])->find();
                $is_default = $a_info['is_default'] ?? -1;
            }

            try {
                Db::transaction(function () use ($t_info, $is_default, $a_info, $uid, $id) {
                    if ($is_default == 0 && $t_info['is_default'] == 1) {//将第1条地址设置为默认
                        $res = $a_info->where(['id'=>$a_info['id']])->save(['is_default'=>1]);
                        if (!$res) {
                            throw new AppException('将第1条地址设置为默认失败');
                        }
                    }
                    $re = $this->model->where(['uid'=>$uid, 'id'=>$id])->save(['del_time'=>msectime()]);
                    if (!$re) {
                        throw new AppException('删除收货地址失败');
                    }
                });
            } catch (\Throwable $exception) {
                setErrLog($exception);
                return res()->fail('删除收货地址异常');
            }
            return res()->success(null, '删除收货地址成功');
        } catch (\Exception $ex){
            return res()->fail('操作异常');
        }
    }
}