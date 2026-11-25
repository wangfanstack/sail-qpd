<?php

namespace app\admin\service\user;

use app\admin\model\user\UserUpgrade;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class UpgradeService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserUpgrade();
        $this->model->relationSearch = true;
    }

    /**
     * 级别变动列表：手机号统一来自用户主表（冗余副本已删除）
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin(['user'], 'LEFT')->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        $arrConfig = arrConfig()->getParams(['user_level']);
        $userLevel = $arrConfig['user_level'];
        $result->each(function ($item) use ($userLevel) {
            if (isset($userLevel[$item['level']])) {
                $item['level_name'] = $userLevel[$item['level']];
                $item['hlevel_name'] = $userLevel[$item['hlevel']];
            }
        });
        // 手机号统一来自 users 主表（冗余副本已删除）；并剥离 user 关联中的密码等敏感字段
        return res()->success($this->stripUserSensitive($result));
    }
}