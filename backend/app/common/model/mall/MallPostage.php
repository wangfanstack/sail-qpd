<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_postage 运费模板
 * @property integer $id (主键)
 * @property integer $shop_id 店铺ID
 * @property string $name 模板名称
 * @property integer $type 默认计算方式【0按件数、1按重量(g)、2体积(cm³)】
 * @property integer $first_value 默认首重/首件【数量】
 * @property string $first_money 默认首重/首件【收费】
 * @property integer $next_value 默认续重/续件【数量，每增加多少就收多一次费，为0表示只需收首重/首件的费用】
 * @property string $next_money 默认续重/续件【收费】
 * @property integer $delivery_hours 最长发货时间【下单到发货不超过多少小时，0表示当天发货】
 * @property string $not_ship_area 不发货地区编码【除此地区不发货外，其它地区都发货，多地区用逗号隔开】
 * @property string $about 备注
 * @property integer $status 是否启用【0否、1是】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallPostage extends BaseModel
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
    protected $table = 'mall_postage';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
