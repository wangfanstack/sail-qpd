<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_spec 商品规格（如：颜色、内存）
 * @property integer $id 小于10为系统预留配置(主键)
 * @property integer $shop_id 店铺id
 * @property string $name 规格名称
 * @property integer $sort 排序
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallGoodsSpec extends BaseModel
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
    protected $table = 'mall_goods_spec';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
