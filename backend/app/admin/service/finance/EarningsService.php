<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinanceEarnings;
use app\admin\model\finance\FinanceEarningsDetail;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;


class EarningsService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinanceEarnings();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        $bonusTypeArr = arrConfig()->getParam('bonus_type');
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($coinArr,$bonusTypeArr){
                $item['amount'] = number_format($item['amount'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['top_fire'] = number_format($item['top_fire'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['rate'] = number_format($item['rate'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['finish'] = number_format($item['finish'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                if (isset($coinArr[$item['coin_id']])){
                    $item['coin_id'] = $coinArr[$item['coin_id']]['name_cn'];
                }
                $item['class_name'] = $bonusTypeArr[$item['class']] ?? '';
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * 获取某条佣金的明细记录
     * @param $id
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getDetailList($id)
    {
        $model = new FinanceEarningsDetail();
        $result = $model->withJoin(['user'])->where('earnings_id', $id)->select();
        return res()->success($result);
    }
}