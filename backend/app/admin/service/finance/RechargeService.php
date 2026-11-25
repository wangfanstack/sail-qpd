<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinanceRecharge;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use think\facade\Db;


class RechargeService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinanceRecharge();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($coinArr){
                $item['amount'] = number_format($item['amount'], ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                $item['fee'] = number_format($item['fee'], ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                $item['rate'] = number_format($item['rate'], ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                $item['finish'] = number_format($item['finish'], ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                if (isset($coinArr[$item['coin_type']])){
                    $item['coin_type'] = $coinArr[$item['coin_type']]['name_cn'];
                }
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if ($info['active'] != 1) {
            return res()->fail('只有已打款且未进行过审核的记录才允许操作');
        }
        Db::startTrans();
        try {
            //更新审核状态信息
            $res = $info->save($data);
            if (!$res) {
                throw new AppException('保存审核状态信息失败');
            }
            //用户充值入账
            if($data['active'] == 2 && $info['finish'] > 0){
                account($info['uid'])->typeCode('rechargeIn')->coinId($info['coin_type'])->fromId($id)->about('充值审核成功入账')->send($info['finish']);
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    public function rechageDelete($id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if ($info['active'] != 0) {
            return res()->fail('只能删除未处理状态下的充值记录');
        }
        $result = $info->delete();
        if(!$result){
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }
}