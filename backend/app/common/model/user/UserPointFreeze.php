<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_point_freeze 积分冻结明细表
 * 积分获得时写入冻结记录（默认冻结 point_freeze_months 个月）
 * @property integer $id
 * @property integer $uid 用户id
 * @property integer $coin_id 币种id（积分币种）
 * @property string $amount 冻结积分数
 * @property integer $freeze_until 解冻时间戳(毫秒)
 * @property integer $from_id 来源id（如活动订单id）
 * @property string $type 来源类型(如mall_activity)
 * @property integer $create_time 创建时间戳(毫秒)
 */
class UserPointFreeze extends BaseModel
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
    protected $table = 'user_point_freeze';

    // 来源类型
    const TYPE_MALL_ACTIVITY = 'mall_activity';
}
