<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_combo 礼包子商品关联表
 * @property integer $id (主键)
 * @property integer $combo_id 礼包商品ID(关联mall_goods.id, is_gift=1)
 * @property integer $goods_id 子商品ID(关联mall_goods.id)
 * @property integer $goods_type 子商品类型快照(0普通/1虚拟)
 * @property integer $sku_id 绑定规格ID(0=未指定/单规格)
 * @property integer $quantity 子商品数量
 * @property integer $sort 排序
 * @property integer $shop_id 店铺ID(多商铺隔离)
 * @property integer $create_time
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallGoodsCombo extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'mall_goods_combo';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
}
