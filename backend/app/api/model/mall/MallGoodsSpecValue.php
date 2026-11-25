<?php

namespace app\api\model\mall;

use app\common\model\mall\MallGoodsSpecValue as CMallGoodsSpecValue;
use support\Log;

class MallGoodsSpecValue extends CMallGoodsSpecValue
{
    /**
     * 获取商品模型规格选项
     * @param array $items_ids
     * @return array
     */
    public function getSpecifications(array $items_ids) : array
    {
        try {
            $where = [];
            $where[] = ['gsv.id', 'in', $items_ids];
            $list = $this->alias('gsv')
                ->field('gs.name, gsv.spec_id, gsv.id, gsv.item')
                ->join(['mall_goods_spec'=>'gs'],'gs.id=gsv.spec_id and gs.del_time is null','left')
                ->where($where)
                ->order('gsv.sort')
                ->group('gsv.id')
                ->select();
            return $list ? $list->toArray() : [];
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}