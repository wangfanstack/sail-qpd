<?php

namespace app\admin\service\user;

use app\admin\model\user\UserAddress;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class AddressService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserAddress();
        $this->model->relationSearch = true;
    }

    /**
     * 收货地址列表：手机号/邮箱统一来自用户主表（冗余副本已删除）
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        // 手机/邮箱合并搜索：单个搜索框同时模糊匹配 user.mobile 与 user.email
        $mobileKw = null;
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && in_array($cond[0], ['user.mobile', 'mobile'], true) && strtoupper((string)($cond[1] ?? '')) === 'LIKE') {
                $mobileKw = trim((string)($cond[2] ?? ''), '%');
                unset($where[$k]);
            }
        }
        $listModel = $this->model->withJoin(['user'], 'LEFT')->order($this->model->sort)->where($where);
        if ($mobileKw !== null) {
            $kw = $mobileKw;
            $listModel = $listModel->where(function ($q) use ($kw) {
                $q->where('user.mobile', 'LIKE', "%{$kw}%")->whereOr('user.email', 'LIKE', "%{$kw}%");
            });
        }
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        // 手机号统一来自 users 主表（冗余副本已删除）；并剥离 user 关联中的密码等敏感字段
        return res()->success($this->stripUserSensitive($result));
    }
}