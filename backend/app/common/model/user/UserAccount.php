<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_account 用户账户表
 * @property integer $id id(主键)
 * @property integer $uid 用户id
 * @property integer $coin_id 账户币种id
 * @property string $amount 可用余额
 * @property string $d_amount 冻结数额
 * @property string $s_amount 锁仓数额
 * @property string $in_amount 累计入数额
 * @property string $out_amount 累计出数额
 * @property integer $status 账户状态(0禁用、1启用)
 * @property integer $create_time 创建时间
 * @property integer $del_time 删除时间
 */
class UserAccount extends BaseModel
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
    protected $table = 'user_account';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
