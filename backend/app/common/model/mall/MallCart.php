<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_cart 商品购物车表
 * @property integer $id ID(主键)
 * @property integer $uid 用户ID
 * @property integer $shop_id 店铺ID
 * @property integer $goods_id 关联goods表ID
 * @property integer $sku_id mall_goods_sku表ID字段
 * @property integer $num 商品数量
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallCart extends BaseModel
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
    protected $table = 'mall_cart';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
