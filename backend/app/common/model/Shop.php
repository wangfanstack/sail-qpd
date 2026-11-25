<?php

namespace app\common\model;

use app\common\model\BaseModel;

/**
 * shop 店铺信息表
 * @property integer $id (主键)
 * @property integer $uid UID【入驻商家对应的用户表UID】
 * @property integer $type 类型【0普通、1自营】
 * @property string $name 店铺名称
 * @property string $mobile 手机号
 * @property string $area 所在地区
 * @property string $address 详细地址
 * @property string $house 门牌号
 * @property string $seat_x 地理坐标【x，纬线=lat】
 * @property string $seat_y 地理坐标【y，经线=lng】
 * @property string $logo 店铺logo
 * @property string $image 背景图片
 * @property string $license 营业执照
 * @property string $about 备注
 * @property integer $sort 排序
 * @property string $safe_password 交易密码
 * @property mixed $class 分类【支持多分类，配置：shop_class】
 * @property integer $status 状态(0未审核、1审核通过、2审核未通过、3已禁用)
 * @property string $reason 驳回原因
 * @property integer $audit_time 审核时间
 * @property integer $update_time 更新时间
 * @property integer $create_time 创建时间
 * @property integer $del_time 删除时间
 */
class Shop extends BaseModel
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
    protected $table = 'shop';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

}
