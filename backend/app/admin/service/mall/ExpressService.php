<?php

namespace app\admin\service\mall;

use app\admin\model\mall\MallExpress;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class ExpressService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallExpress();
    }

    public function add($data)
    {
        $where = [
            ['name', '=', $data['name']],
            ['del_time', '=', null]
        ];
        if ($this->model->where($where)->find()) {
            return res()->fail('快递公司名称已存在');
        }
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
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $where = [
            ['id', '<>', $data['id']],
            ['name', '=', $data['name']],
            ['del_time', '=', null]
        ];
        $exist = $this->model->where($where)->count();
        if ($exist) {
            return res()->fail('快递公司名称已存在，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

}