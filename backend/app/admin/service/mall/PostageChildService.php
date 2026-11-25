<?php

namespace app\admin\service\mall;

use app\admin\model\mall\MallPostageChild;
use app\admin\model\Region;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class PostageChildService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->isPage = false;
        $this->model = new MallPostageChild();
    }

    public function getList($postage_id)
    {
        $r_model = new Region();
        $listModel = $this->model->where('postage_id', $postage_id);
        $result = $listModel->select()->each(function ($item) use ($r_model){
            $area_str = '';
            if(!empty($item['postage_area'])) {
                $not_area = explode(',', $item['postage_area']);
                foreach ($not_area as $k=>$v){
                    if(!empty($v)) {
                        $area_str .= !empty($area_str) ? ';' : '';
                        $area_str .= $r_model->getAreaNameStr($v);
                    }
                }
            }
            $item['postage_area'] = $area_str;
        });
        return res()->success($result);
    }

    public function add($data)
    {
        $where = [
            ['postage_id', '=', $data['postage_id']],
            ['title', '=', $data['title']],
            ['del_time', '=', null]
        ];
        if ($this->model->where($where)->find()) {
            return res()->fail('子模板名称已存在');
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
            ['postage_id', '<>', $data['postage_id']],
            ['title', '=', $data['title']],
            ['del_time', '=', null]
        ];
        $exist = $this->model->where($where)->count();
        if ($exist) {
            return res()->fail('子模板名称已存在，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    public function getPostageChildInfo($id)
    {
        $info = $this->model->find($id);
        if (empty($info) && empty($info->toArray())) {
            return res()->fail('子模板数据不存在');
        }
        $info = $info->toArray();
        $area_str = '';
        $provinces = '';
        $cities = '';
        $counties = '';
        $r_model = new Region();
        if(!empty($info['postage_area'])) {
            $not_area = explode(',', $info['postage_area']);
            foreach ($not_area as $item){
                if(!empty($item)) {
                    $lastFour = substr($item, -4);
                    $lastTwo = substr($item, -2);
                    if($lastFour == '0000'){
                        $provinces .= !empty($provinces) ? ','.$item : $item;
                    }elseif($lastTwo == '00'){
                        $cities .= !empty($cities) ? ','.$item : $item;
                    }else{
                        $counties .= !empty($counties) ? ','.$item : $item;
                    }
                    $area_str .= !empty($area_str) ? ',' : '';
                    $area_str .= $r_model->getAreaNameStr($item);
                }
            }
        }
        $info['postage_area_provinces'] = $provinces;
        $info['postage_area_cities'] = $cities;
        $info['postage_area_counties'] = $counties;
        $info['postage_area_str'] = $area_str;
        return ['info'=>$info];
    }

    public function savePostageChildFeeArea($postData) {
        $id = $postData['id'] ?? 0;
        $info = $this->model->find($id);
        if (empty($info) && empty($info->toArray())) {
            return res()->fail('模板数据不存在');
        }
        $areaCodeStr = '';
        $provinces = $postData['provinces'] ?? '';
        $areaCodeStr .= empty($provinces) ? '' : $provinces;
        $cities = $postData['cities'] ?? '';
        $areaCodeStr .= empty($cities) ? '' : ','.$cities;
        $counties = $postData['counties'] ?? '';
        $areaCodeStr .= empty($counties) ? '' : ','.$counties;
        $areaCodeArr = explode(",",$areaCodeStr);
        $areaCodeArr = array_diff($areaCodeArr, [null, '']);
        $areaCode = implode(",",$areaCodeArr);
        $update_data = [
            'postage_area' =>$areaCode,
            'update_time' =>msectime(),
        ];
        $res = $this->model->where(['id'=>$id])->save($update_data);
        if(!$res){
            return res()->fail('操作失败');
        }
        return res()->success(null, '保存成功');
    }

}