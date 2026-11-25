<?php

namespace app\api\model;

class Region extends \app\common\model\Region
{
    /**
     * @param array $where
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList(array $where)
    {
        return $this->where($where)->select()->toArray();
    }

    /**
     * Notes:根据地区编码获取对应的省、市、县区名称
     * @param string $area_code
     * @return array
     */
    public function getAreaName($area_code)
    {
        /*获取省市区*/
        $area_code_arr = [
            substr($area_code,0,2).'0000',
            substr($area_code,0,4).'00',
            $area_code
        ];

        $where=[
            ['area_code','in',$area_code_arr],
        ];
        $return = $this->where($where)->field('area_code,area_name')->order('area_code asc')->select();
        return $return->toArray();
    }

    /**
     * 分级获取列表
     * @param $where
     * @return array
     */
    public function getRegionArr($where)
    {
        $list = $this->where($where)->order('area_code','asc')->select();
        return $list->toArray();
    }
    /**
     * Notes:通过地区编号获取城市地址
     * @param $area [区域码 例:450100]
     * @return string [广西壮族自治区南宁市]
     */
    public function getAreaNameStr($area): string{
        //城市编号换取名称
        $area_list = $this->getAreaName($area);
        $area_name_arr = array_column($area_list,'area_name');
        //直辖市省市同名，相邻去重避免「北京市北京市东城区」
        $area_name_arr = $this->uniqueAdjacentNames($area_name_arr);
        return $area_name_arr ? implode('', $area_name_arr) : '';
    }
}