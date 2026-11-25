<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_sign_qualification 签到资格表
 * @property integer $id (主键)
 * @property integer $uid 用户id
 * @property integer $order_id 关联订单
 * @property string $start_date 资格开始时间
 * @property string $end_date 资格结束时间
 * @property integer $status 状态(0无效、1进行中、2已结束）
 * @property integer $sign_times 累计签到天数
 * @property string $sign_last_date 最后一次签到日期
 * @property string $reward 每次签到奖励
 * @property integer $del_time
 */
class UserSignQualification extends BaseModel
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
    protected $table = 'user_sign_qualification';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = false;
    
    protected $updateTime = false;
    
    protected $deleteTime = 'del_time';

    /**
     * @param $store_id
     * @return int|\think\db\Query
     */
    public function getStoreSignNum($store_id)
    {
        return $this->where('store_id', $store_id)->count();
    }
}
