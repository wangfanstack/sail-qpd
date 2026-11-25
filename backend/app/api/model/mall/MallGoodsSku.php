<?php

namespace app\api\model\mall;

use app\common\model\mall\MallGoodsSku as CMallGoodsSku;
use support\Log;
use think\facade\Db;

class MallGoodsSku extends CMallGoodsSku
{


    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getImageAttr($val){
        return getFilesAttr($val);
    }
    /**
     * 增减商品库存 并相应增减规格对应的库存
     * @param $sku_id
     * @param $num
     * @param $type         [1 - 增加库存 ,0 -减库存]
     * @return bool
     */
    public function changeStore($sku_id, $num, $type): bool{
        try {
            $where = [
                ['id', '=', $sku_id],
            ];
            $data = [];
            $data['update_time'] = msectime();
            $data['store'] = $type == 0 ? Db::raw('`sale`-'.$num) : Db::raw('`store`+'.$num);
            $data['sale'] = $type == 0 ? Db::raw('`sale`+'.$num) : Db::raw('IF(sale >= '.$num.', sale-'.$num.', 0)');
            return $this->where($where)->whereNull('del_time')->save($data);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return false;
        }
    }
    /**
     * 通过商品id值获取对应规格值
     * @param $goods_id
     * @return string
     */
    public function getSpecValueIdArr($goods_id): string
    {
        try {
            $where = [];
            $where[] = ['goods_id', '=', $goods_id];
            $res = $this->where($where)->order('id')->value('GROUP_CONCAT(`key` SEPARATOR "_") AS items_id'); // 获取规格项
            return empty($res) ? '' : $res;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return '';
        }
    }

    /**
     * 获取多规格
     * @param $goods_id
     * @param null $specValueIds
     * @return array
     */
    public function getDifference($goods_id, $specValueIds = null) : array {
        try {
            $where = [];
            $where[] = ['gs.goods_id', '=', $goods_id];
            if ($specValueIds){
                if (!is_array($specValueIds)){
                    $specValueIds = [$specValueIds];
                }
                $where[] = ['gs.id','in', $specValueIds];
            }
            $field = 'gs.id,gs.key,gs.key_name,gs.price,gs.market_price,gs.image,gs.store,gs.pv';
            $list = $this->alias('gs')
                ->where($where)
                ->field($field)
                ->order('gs.id')
                ->select();
            return $list ? $list->toArray() : [];
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

}