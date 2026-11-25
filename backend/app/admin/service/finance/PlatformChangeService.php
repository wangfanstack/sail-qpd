<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinancePlatformChange;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\model\Users;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;


class PlatformChangeService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinancePlatformChange();
        $this->model->relationSearch = true;
    }

    /**
     * 定制列表
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        // 手机/邮箱合并搜索：单个搜索框同时模糊匹配 user.mobile 与 user.email
        $mobileKw = null;
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && in_array($cond[0], ['user.mobile', 'mobile'], true) && strtoupper((string)($cond[1] ?? '')) === 'LIKE') {
                $mobileKw = trim((string)($cond[2] ?? ''), '%');
                unset($where[$k]);
            }
        }
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        if ($mobileKw !== null) {
            $kw = $mobileKw;
            $listModel = $listModel->where(function ($q) use ($kw) {
                $q->where('user.mobile', 'LIKE', "%{$kw}%")->whereOr('user.email', 'LIKE', "%{$kw}%");
            });
        }
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($coinArr){
                $item['amount'] = number_format($item['amount'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['balance'] = number_format($item['balance'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['admin_name'] = $item['admin_id'] > 2 ? $item['admin_name'] : 'admin';
                if (isset($coinArr[$item['coin_id']])){
                    $item['coin_id'] = $coinArr[$item['coin_id']]['name_cn'];
                }
            });
        } else {
            $result = $listModel->select();
        }
        // 剥离 user 关联中的密码等敏感字段，仅保留手机号/邮箱
        return res()->success($this->stripUserSensitive($result));
    }

    public function add($data)
    {
        $user_model = new Users();
        $where = [
            ['username|mobile|email', '=', $data['username']],
            ['status', '=', 1]
        ];
        $u_info = $user_model->where($where)->find();
        if (!$u_info) {
            return res()->fail('用户不存在');
        }
        $amount = abs(mul($data['amount'], 1, 2));
        $data['uid'] = $u_info['id'];
        $data['username'] = $u_info['username'];
        $balance = account($u_info['id'])->coinId($data['coin_id'])->balance();
        if($data['type'] == '-'){
            $tip = '减';
            if ($balance < $data['amount']) {
                return res()->fail('用户账户余额不足');
            }
            $data['balance'] = bcsub($balance, $amount, 4);
            $data['amount'] = -$amount;
            $is_dec = true;
            $type_code = 'platformOut';
        }else{
            $tip = '增';
            $data['amount'] = $amount;
            $data['balance'] = bcadd($balance, $amount, 4);
            $is_dec = false;
            $type_code = 'platformIn';
        }
        unset($data['type']);

        Db::startTrans();
        try {
            $id = $this->model->insertAuto($data);
            if (!$id) {
                throw new AppException('添加增减记录失败');
            }
            //入账操作
            account($u_info['id'])->typeCode($type_code)->coinId($data['coin_id'])->fromId($id)->about($data['about'])->dec($is_dec)->send($amount);
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail($tip.'账户余额失败');
        }
        return res()->success(null, $tip.'账户余额成功');
    }
}