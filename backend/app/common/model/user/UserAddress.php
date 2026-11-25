<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_address 用户收货地址表
 * @property integer $id ID(主键)
 * @property integer $uid 用户id
 * @property string $username 用户编号
 * @property string $shipping_name 收货人姓名
 * @property string $shipping_tel 收货人电话
 * @property string $shipping_area 收货人地区编码
 * @property string $shipping_address 收货人地址
 * @property string $shipping_house 楼栋门牌号
 * @property integer $is_default 是否默认（0否 1是）【同一用户只能有一条默认】
 * @property integer $create_time 
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class UserAddress extends BaseModel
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
    protected $table = 'user_address';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
