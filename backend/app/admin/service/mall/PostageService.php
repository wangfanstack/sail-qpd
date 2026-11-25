<?php

namespace app\admin\service\mall;

use app\admin\model\mall\MallPostage;
use app\admin\model\Region;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use support\Log;

class PostageService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallPostage();
    }

    public function getList($data)
    {
        $r_model = new Region();
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($r_model){
                $area_str = '';
                if(!empty($item['not_ship_area'])) {
                    $not_area = explode(',', $item['not_ship_area']);
                    foreach ($not_area as $k=>$v){
                        if(!empty($v)) {
                            $area_str .= !empty($area_str) ? ';' : '';
                            $area_str .= $r_model->getAreaNameStr($v);
                        }
                    }
                }
                $item['not_ship_area'] = $area_str;
            });
        } else {
            $result = $listModel->select();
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
            return res()->fail('模板名称已存在');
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
            return res()->fail('模板名称已存在，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    public function getPostageInfo($id)
    {
        $info = $this->model->find($id);
        if (empty($info) && empty($info->toArray())) {
            return res()->fail('数据不存在');
        }
        $info = $info->toArray();
        $area_str = '';
        $provinces = '';
        $cities = '';
        $counties = '';
        $r_model = new Region();
        if(!empty($info['not_ship_area'])) {
            $not_area = explode(',', $info['not_ship_area']);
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
        $info['not_ship_area_provinces'] = $provinces;
        $info['not_ship_area_cities'] = $cities;
        $info['not_ship_area_counties'] = $counties;
        $info['not_ship_area_str'] = $area_str;
        return ['info'=>$info];
    }
    //更新模板不发地区数据
    public function savePostageNoShip($postData) {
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
            'not_ship_area' =>$areaCode,
            'update_time' =>msectime(),
        ];
        $res = $this->model->where(['id'=>$id])->save($update_data);
        if(!$res){
            return res()->fail('操作失败');
        }
        return res()->success(null, '保存成功');
    }

    /**
     * Notes: 获取地区数据
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getAreaJsonList() {
        //数据存redis，查询没有再重新生成
        $areaData = [];
        $where = [];
        $where[] = ['status', '=', 1];
        $RegionModel = new Region();
        $areaList = $RegionModel->where($where)->field('id,area_code,area_name')->order('area_code','asc')->select();
        if($areaList){
            $areaList = $areaList->toArray();
            //直辖市特别处理
            $dif = [
                '1102'=>1101,
                '1202'=>1201,
                '3102'=>3101,
                '5002'=>5001,
                '5003'=>5001
            ];
            $dif_key = array_keys($dif);
            foreach ($areaList as $item) {
                $lastFour = substr((string)($item['area_code'] ?? ''), -4);
                $lastTwo = substr((string)($item['area_code'] ?? ''), -2);
                $firstTwo = substr((string)($item['area_code'] ?? ''), 0,2);
                $firstFour = substr((string)($item['area_code'] ?? ''), 0,4);
                //省
                if($lastFour == '0000'){
                    $firstTwo = substr((string)($item['area_code'] ?? ''), 0,2);
                    if(!isset($areaData[$firstTwo])){
                        $areaData[$firstTwo] = [
                            'regionCode' => $item['area_code'],
                            'regionName' => $item['area_name'],
                            'cities' => []
                        ];
                    }
                }else{
                    //市
                    if(!isset($areaData[$firstTwo]['cities'][$firstFour]) && $lastTwo == '00'){
                        $areaData[$firstTwo]['cities'][$firstFour] = [
                            'regionCode' => $item['area_code'],
                            'regionName' => $item['area_name'],
                            'counties' => []
                        ];
                    }else{
                        if(in_array($firstFour,$dif_key)){
                            $firstFour = $dif[$firstFour];
                        }
                        $areaData[$firstTwo]['cities'][$firstFour]['counties'][] = [
                            'regionCode' => $item['area_code'],
                            'regionName' => $item['area_name'],
                            'children' => []
                        ];
                    }
                }
            }
        }
        //去key处理
        if($areaData){
            $areaData = array_values($areaData);
            foreach ($areaData as $key => $areaDatum) {
                $areaData[$key]['cities'] = array_values($areaDatum['cities']);
            }
        }
        return $areaData;
    }

    public function getAreaNameList($areaCode) {
        $return = ['areaName' =>''];
        if(empty($areaCode)){
            return $return;
        }
        $areaCodeArr = explode(',',$areaCode);
        $RegionModel = new Region();
        $areaNameStr = '';
        foreach ($areaCodeArr as $item) {
            $str = $RegionModel->getAreaNameStr($item);
            if($areaNameStr){
                $areaNameStr .= empty($str) ? $areaNameStr : '，'.$str;
            }else{
                $areaNameStr = $str;
            }
        }
        $return['areaName'] = $areaNameStr;
        return $return;
    }

}