<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_income 用户收益日累计表
 * @property integer $id (主键)
 * @property integer $uid 用户id
 * @property integer $type 类型(默认0，具体到每个奖项)
 * @property string $amount 收益数额
 * @property string $income_date 收益日期
 * @property integer $create_time 创建时间
 * @property integer $del_time 删除时间(0未删除)
 */
class UserIncome extends BaseModel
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
    protected $table = 'user_income';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
