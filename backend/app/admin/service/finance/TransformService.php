<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinanceTransform;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;


class TransformService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinanceTransform();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($coinArr){
                $item['amount'] = number_format($item['amount'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['fee'] = number_format($item['fee'], ($coinArr[$item['coin_id']]['places'] ?? 2), '.', '');
                $item['rate'] = number_format($item['rate'], ($coinArr[$item['to_coin_id']]['places'] ?? 2), '.', '');
                $item['finish'] = number_format($item['finish'], ($coinArr[$item['to_coin_id']]['places'] ?? 2), '.', '');
                if (isset($coinArr[$item['coin_id']])){
                    $item['coin_id'] = $coinArr[$item['coin_id']]['name_cn'];
                }
                if (isset($coinArr[$item['to_coin_id']])){
                    $item['to_coin_id'] = $coinArr[$item['to_coin_id']]['name_cn'];
                }
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

}