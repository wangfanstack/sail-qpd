<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_express_info 快递单物流信息
 * @property integer $id (主键)
 * @property integer $type 类型【0商品订单】
 * @property integer $ship_id 发货记录ID（关联mall_ship表ID）
 * @property string $express_name 快递公司
 * @property string $express_number 快递公司编号
 * @property string $courier_number 快递单号
 * @property string $info 物流信息
 * @property integer $status 0待揽件，2-在途中,3-签收,4-问题件
 * @property string $time 物流更新时间
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 
 * @property string $about 备注
 */
class MallExpressInfo extends BaseModel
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
    protected $table = 'mall_express_info';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
