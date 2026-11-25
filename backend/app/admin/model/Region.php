<?php


namespace app\admin\model;


use support\Log;

class Region extends \app\common\model\Region
{
    /**
     * 获取地区名称
     * @param $shipping_area
     * @return array
     */
    public function getAreaName($shipping_area){
        try {
            /*获取省市区*/
            $area_code_arr = [
                substr($shipping_area,0,2).'0000',
                substr($shipping_area,0,4).'00',
                $shipping_area
            ];

            $where=[
                ['area_code','in',$area_code_arr],
            ];

            $list = $this->where($where)
                ->field('area_code,area_name')
                ->order('area_code asc')
                ->select();
            return $list ? $list->toArray() : [];
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * Notes:通过地区编号获取城市地址
     * @param $area [区域码 例:450100]
     * @return string [广西壮族自治区南宁市]
     */
    public function getAreaNameStr($area): string{
        try {
            //城市编号换取名称
            $area_list = $this->getAreaName($area);
            if($area_list){
                $area_name_arr = array_column($area_list,'area_name');
                //直辖市省市同名，相邻去重避免「北京市北京市东城区」
                $area_name_arr = $this->uniqueAdjacentNames($area_name_arr);
                return implode('', $area_name_arr);
            }
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
        }
        return '';
    }

}