<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_activity_grant_log 积分赠送台账
 * @property integer $id 主键
 * @property integer $activity_id 活动ID
 * @property string $activity_name 冗余活动名称
 * @property integer $order_id 来源订单ID
 * @property integer $uid 获赠用户ID
 * @property string $username 冗余用户编号
 * @property integer $goods_id 关联商品ID
 * @property string $goods_name 冗余商品名称
 * @property integer $coin_id 发放币种ID
 * @property float $point 实际发放积分数
 * @property integer $status 状态【1=成功、2=失败】
 * @property string $err_msg 失败原因
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallActivityGrantLog extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'mall_activity_grant_log';
    protected $pk = 'id';

    /** 发放成功 */
    const STATUS_SUCCESS = 1;
    /** 发放失败（待重试） */
    const STATUS_FAIL = 2;

    const STATUS_MAP = [
        self::STATUS_SUCCESS => '成功',
        self::STATUS_FAIL => '失败',
    ];
}
