<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/5
 * Time: 15:06
 */

namespace app\admin\service\system;

use app\admin\model\system\SystemParameterGroup;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class ParamsGroupService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->isPage = false;
        $this->model = new SystemParameterGroup();
    }

    public function add($data)
    {
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)){
            return res()->fail('数据不存在');
        }
        $exist = $this->model->where('group', $data['group'])->where('id', '<>', $info['id'])->count();
        if ($exist) {
            return res()->fail('标识重复，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }
}