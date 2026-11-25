<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemCoin;
use app\admin\model\system\SystemRate;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class RateService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemRate();
        $this->isPage = true;
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        $coinArr = (new SystemCoin())->column('name_cn','id');
        $result = $result->toArray();
        foreach ($result['data'] as &$item){
            if (isset($coinArr[$item['f_coin_id']])){
                $item['f_coin_id'] = $coinArr[$item['f_coin_id']];
            }
            if (isset($coinArr[$item['t_coin_id']])){
                $item['t_coin_id'] = $coinArr[$item['t_coin_id']];
            }
        }
        return res()->success($result);
    }
}