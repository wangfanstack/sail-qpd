<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_ship 发货表
 * @property integer $id (主键)
 * @property string $express_name 快递公司
 * @property string $express_number 快递单号
 * @property integer $ship_type 发货方式【0快递 1自提】
 * @property string $pickup_name 提货人姓名（自提）
 * @property string $pickup_tel 提货人手机号（自提）
 * @property integer $quantity 发货总数量
 * @property integer $ship_time 发货时间
 * @property integer $rec_time 收货时间
 * @property integer $update_time 更新时间
 * @property integer $create_time 创建时间
 * @property integer $del_time
 */
class MallShip extends BaseModel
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
    protected $table = 'mall_ship';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
