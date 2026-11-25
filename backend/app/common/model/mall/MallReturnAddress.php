<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_return_address 退货地址表
 * @property integer $id (主键)
 * @property string $name 收货人姓名
 * @property string $phone 联系电话
 * @property string $province 省份
 * @property string $city 城市
 * @property string $district 区县
 * @property string $address 详细地址
 * @property integer $is_default 是否默认（0否 1是）
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 */
class MallReturnAddress extends BaseModel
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
    protected $table = 'mall_return_address';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
}
