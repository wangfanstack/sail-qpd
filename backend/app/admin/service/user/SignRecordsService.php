<?php


namespace app\admin\service\user;

use app\admin\model\user\UserSignRecords;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class SignRecordsService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserSignRecords();
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->alias('sr')->join(['users'=>'u'], 'u.id=sr.uid', 'left')
            ->field('sr.*,u.username,u.mobile,u.level,u.level_v')
            ->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        $arrConfig = arrConfig()->getParams(['user_level']);
        $userLevel = $arrConfig['user_level'];
        foreach ($result as &$item) {
            $item['level_name'] = $userLevel[max($item['level'], $item['level_v'])];
        }
        return res()->success($result);
    }
}