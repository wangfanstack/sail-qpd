<?php

namespace app\admin\service\mall;

use app\admin\model\mall\MallBrand;
use app\admin\model\mall\MallGoods;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class BrandService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallBrand();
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
        $g_model = new MallGoods();
        foreach ($result as $key=>$value){
            $g_info = $g_model->where(['brand_id'=>$value['id']])->find();
            $value['g_count'] = !empty($g_info) ? 1 : 0;
            $result[$key] = $value;
        }
        return res()->success($result);
    }

    public function add($data)
    {
        $where = [
            ['name', '=', $data['name']],
            ['del_time', '=', null]
        ];
        if ($this->model->where($where)->find()) {
            return res()->fail('品牌名称已存在');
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
            return res()->fail('品牌名称已存在，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    public function brandDelete($id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $good_model = new MallGoods();
        $g_info = $good_model->where(['brand_id'=>$id])->find();
        if (!empty($g_info)) {
            return res()->fail('当前品牌下存在商品，只能删除未绑定有商品的品牌记录');
        }
        $result = $info->delete();
        if(!$result){
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }

    public function getJsonList()
    {
        $listModel = $this->model->order($this->model->sort);
        $result = $listModel->select();
        return res()->success($result);
    }
}