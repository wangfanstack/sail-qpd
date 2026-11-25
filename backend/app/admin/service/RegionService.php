<?php


namespace app\admin\service;


use app\admin\model\Region;
use app\admin\traits\CurdService;

class RegionService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new Region();
    }

    public function getJsonList($data)
    {
        $area_code = $data['area_code'];
        // 只返回启用记录；已撤销的历史区划（status=0）不进入地区选择器
        $where = [];
        $where[] = ['status', '=', 1];
        if ($area_code == '') {
            $where[] = ['area_code', 'like', '%%0000'];
        } else if (substr($area_code, 2, 4) == '0000') {
            $firstCode = substr($area_code, 0, 2);
            $where[] = ['area_code', 'like', $firstCode . '%%00'];
            $where[] = ['area_code', '<>', $firstCode . '0000'];
        } else if (substr($area_code, 4, 2) == '00') {
            $firstCode = substr($area_code, 0, 4);
            $where[] = ['area_code', 'like', $firstCode . '%%'];
            $where[] = ['area_code', '<>', $firstCode . '00'];
        } else {
            $where[] = ['area_code', 'like', substr($area_code, 0, 4) . '%%'];
        }
        $result = $this->model->where($where)->order(['area_code' => 'asc'])->select();
        return res()->success($result);
    }
}