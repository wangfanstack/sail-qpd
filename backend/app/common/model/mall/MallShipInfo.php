<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_ship_info 发货明细表
 * @property integer $ship_id 
 * @property integer $order_goods_id 关联mall_order_goods表ID
 * @property integer $quantity 发货数量
 */
class MallShipInfo extends BaseModel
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
    protected $table = 'mall_ship_info';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = false;
    
    protected $updateTime = false;
    
    protected $deleteTime = false;
    
}
