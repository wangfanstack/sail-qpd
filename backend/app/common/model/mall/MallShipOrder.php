<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_ship_order 发货与订单关联表
 * @property integer $id (主键)
 * @property integer $ship_id 发货ID(关联shop_ship表ID)
 * @property integer $order_id 订单表ID(关联shop_order表ID)
 */
class MallShipOrder extends BaseModel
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
    protected $table = 'mall_ship_order';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = false;
    
    protected $updateTime = false;
    
    protected $deleteTime = false;
    
}
