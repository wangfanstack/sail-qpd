<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_store 商品库存变动表
 * @property integer $id ID(主键)
 * @property integer $goods_id 关联goods表ID
 * @property integer $sku_id mall_goods_sku表ID字段
 * @property integer $type 变动方式【0加库存、1减库存】
 * @property integer $amount 变动数量
 * @property integer $balance 变动后数量
 * @property string $about 备注
 * @property string $from_id 来源id(类似订单id，用于后台追溯)
 * @property integer $from_uid 来源用户id
 * @property string $from_name 来源用户username
 * @property mixed $admin_id 操作管理员ID【用户购买留空】
 * @property string $admin_name 操作管理员账号【用户购买留空】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallGoodsStore extends BaseModel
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
    protected $table = 'mall_goods_store';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
