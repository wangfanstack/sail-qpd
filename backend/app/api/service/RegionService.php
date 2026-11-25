<?php


namespace app\api\service;

use app\api\model\Region;
use app\api\model\user\UserAgent;

class RegionService
{
    /**
     * 区域模型
     * 必须显式声明属性：PHP 8.2+ 对未声明属性赋值会触发 Deprecated，
     * 本项目 error_reporting=E_ALL 时会被转成 ErrorException 导致接口 500。
     * @var Region
     */
    protected $model;

    public function __construct()
    {
        $this->model = new Region();
    }

    public function getList(int $type, $area_code)
    {
        // area_code 可能未传（null），先归一为字符串，避免 substr() 收到 null 触发弃用告警
        $area_code = (string)($area_code ?? '');
        // 只返回启用记录（status=1）；已撤销的历史区划（status=0）不进入选择列表，
        // 但仍可通过 getAreaName() 反查名称，保证历史订单/地址展示不受影响
        $where = [];
        $where[] = ['status', '=', 1];
        if ($type == 2) {
            // 县区级（注意：不能重置 $where，否则会丢掉 status 过滤）
            $where[] = ['area_code', '<>', $area_code];
            $where[] = ['area_code', 'like', substr($area_code, 0, 4) . '%%'];
        } elseif ($type == 1) {
            // 市级（同上，保留 status 过滤）
            $firstCode = substr($area_code, 0, 2);
            $where[] = ['area_code', 'like', $firstCode . '%%00'];
            $where[] = ['area_code', '<>', $firstCode . '0000'];
        } else {
            $where[] = ['area_code', 'like', '%0000'];//省级
        }
        $list = $this->model->getList($where);
        //判断区域是否被代理
        $uaModel = new UserAgent();
        $areaArr = $uaModel->getHasAreaList();
        foreach ($list as &$item){
            if(in_array($item['area_code'], $areaArr)){
                $item['has'] = 1;
            }else{
                $item['has'] = 0;
            }
        }
        return $list;
    }

    public function getSeat($seat_x, $seat_y){
        $where = [];
        $address = getGeoName($seat_x, $seat_y);
        // getGeoName 请求失败/返回非 JSON 时可能是 null 或 false，
        // 直接取数组键会触发 "Trying to access array offset on value of type null" 并被打成 500
        if (empty($address) || !isset($address['status']) || $address['status'] != 0) {
            return res()->fail('地址无效');
        }
        $address_component = $address['result']['address_component'] ?? [];
        if(empty($address_component['district'])){//精确到区
            return res()->fail('地址无效');
        }

        $where[] = ['area_name','like','%'.$address_component['district'].'%'];
        $regionList = $this->model->getRegionArr($where);
        if(!$regionList){
            return res()->fail('地址无效');
        }
        $regionList = $this->model->getAreaName($regionList[0]['area_code']);
        return $regionList;
    }
}