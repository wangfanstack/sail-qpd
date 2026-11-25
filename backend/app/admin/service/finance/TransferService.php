<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinanceTransfer;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;


class TransferService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinanceTransfer();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        // 手机/邮箱合并搜索：转出用户(user.mobile)与转入用户(touser.mobile)各自同时模糊匹配邮箱
        $mobileKws = [];
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && strtoupper((string)($cond[1] ?? '')) === 'LIKE'
                && ($cond[0] === 'user.mobile' || $cond[0] === 'touser.mobile')) {
                $mobileKws[$cond[0]] = trim((string)($cond[2] ?? ''), '%');
                unset($where[$k]);
            }
        }
        $listModel = $this->model->withJoin(['user', 'touser'])->order($this->model->sort)->where($where);
        foreach ($mobileKws as $field => $kw) {
            $emailField = str_replace('.mobile', '.email', $field);
            $listModel = $listModel->where(function ($q) use ($field, $emailField, $kw) {
                $q->where($field, 'LIKE', "%{$kw}%")->whereOr($emailField, 'LIKE', "%{$kw}%");
            });
        }
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($coinArr){
                $item['amount'] = number_format($item['amount'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['fee'] = number_format($item['fee'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['finish'] = number_format($item['finish'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                if (isset($coinArr[$item['coin_id']])){
                    $item['coin_name'] = $coinArr[$item['coin_id']]['name_cn'];
                }
            });
        } else {
            $result = $listModel->select();
        }
        // 剥离 user/touser 关联中的密码等敏感字段，仅保留手机号/邮箱
        return res()->success($this->stripUserSensitive($result, ['user', 'touser']));
    }

}