<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_spec_value 商品规格值（如：白色、绿色）
 * @property integer $id 小于10为系统预留配置(主键)
 * @property integer $shop_id 店铺id
 * @property integer $spec_id 规格id【关联goods_spec的ID】
 * @property string $item 规格项
 * @property integer $sort 排序
 * @property integer $create_time 
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallGoodsSpecValue extends BaseModel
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
    protected $table = 'mall_goods_spec_value';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
