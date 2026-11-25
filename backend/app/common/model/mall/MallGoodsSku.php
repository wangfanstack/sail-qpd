<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_sku 商品sku
 * @property integer $id id(主键)
 * @property integer $goods_id 商品id
 * @property string $image 图片
 * @property string $key 规格值ID(对应goods_spec_value的ID) 下划线格式
 * @property string $key_name 规格值名中文(对应goods_spec_value的item) 下划线格式
 * @property string $weight 重量(g)
 * @property string $bulk 体积(cm³)
 * @property string $price 销售价【商城普通销售价，允许其它专区扩展专区对应价格】
 * @property string $market_price 原价【划线价】
 * @property string $cost_price 成本价【进货价】
 * @property integer $store 库存【0=缺货、其它=实际库存量】
 * @property integer $sale 销量
 * @property string $pv PV值
 * @property integer $create_time
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallGoodsSku extends BaseModel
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
    protected $table = 'mall_goods_sku';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
