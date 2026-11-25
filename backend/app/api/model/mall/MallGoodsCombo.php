<?php

namespace app\api\model\mall;

use app\common\model\mall\MallGoodsCombo as BaseMallGoodsCombo;
use support\Log;

class MallGoodsCombo extends BaseMallGoodsCombo
{
    /**
     * 获取礼包组合子项明细（含子商品名称/主图/类型/规格/价格，供商品详情 combo_list）
     * 价格：绑定规格(sku_id)取规格价，未绑定取商品最低SKU价
     * @param int $comboId 礼包商品ID
     * @return array
     */
    public function getComboDetailList(int $comboId): array
    {
        try {
            $list = $this->alias('gc')
                ->field('gc.id,gc.combo_id,gc.goods_id,gc.sku_id,gc.goods_type,gc.quantity,gc.sort,
                    g.name as goods_name,g.image,g.status as goods_status,
                    ifnull(gs.key_name,"") as key_name,
                    if(gc.sku_id > 0 and gs.price is not null, gs.price,
                        (select min(gs2.price) from mall_goods_sku gs2 where gs2.goods_id = g.id and gs2.del_time is null)) as price')
                ->join(['mall_goods' => 'g'], 'gc.goods_id = g.id', 'left')
                ->join(['mall_goods_sku' => 'gs'], 'gc.sku_id = gs.id and gs.del_time is null', 'left')
                ->where('gc.combo_id', $comboId)
                ->whereNull('gc.del_time')
                ->order('gc.sort', 'asc')
                ->order('gc.id', 'asc')
                ->select();
            $list = $list ? $list->toArray() : [];
            // 子商品图片格式化（与主商品 image 同构：{path,url}）
            foreach ($list as $k => $item) {
                $list[$k]['image'] = getFilesAttr($item['image'] ?? '');
                $list[$k]['price'] = formatMoney($item['price'] ?? 0);
            }
            return $list;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 获取礼包组合子项原始行（下单展开用）
     * @param int $comboId
     * @return array
     */
    public function getComboRows(int $comboId): array
    {
        try {
            $list = $this->where('combo_id', $comboId)
                ->whereNull('del_time')
                ->order('sort', 'asc')
                ->order('id', 'asc')
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}
