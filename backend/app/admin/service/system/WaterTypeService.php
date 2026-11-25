<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/25
 * Time: 11:48
 */

namespace app\admin\service\system;

use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\model\system\SystemCoin;
use app\common\model\system\SystemWaterType;

class WaterTypeService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemWaterType();
        $this->isPage = false;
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
        $coin = (new SystemCoin())->column('name_cn','id');
        $result = $result->toArray();
        foreach ($result as &$item){
            if ($item['coin_ids']){
                $temp = [];
                foreach ($item['coin_ids'] as $coin_id){
                    if (isset($coin[$coin_id])){
                        $temp[] = $coin[$coin_id];
                    }
                }
                $item['coin_ids'] = $temp;
            }
        }
        return res()->success($result);
    }

    public function getJsonList()
    {
        //$where[] = ['pid', '>', 0];
        $where = [];
        $listModel = $this->model->order($this->model->sort)->where($where);
        $result = $listModel->select();
        $result = $result->toArray();
        return res()->success($result);
    }

    public function add($data)
    {
        if ($this->model->where('name', $data['name'])->find()) {
            return res()->fail('名称已存在');
        }
        if ($this->model->where('code', $data['code'])->find()) {
            return res()->fail('别名已存在');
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
        $exist = $this->model->where('name', $data['name'])->where('id', '<>', $info['id'])->count();
        if ($exist) {
            return res()->fail('名称已存在，请重新输入');
        }
        $exist = $this->model->where('code', $data['code'])->where('id', '<>', $info['id'])->count();
        if ($exist) {
            return res()->fail('别名已存在，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }
}