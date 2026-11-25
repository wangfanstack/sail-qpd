<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_sign_records 签到记录表
 * @property integer $id (主键)
 * @property integer $sign_id 签到资格id
 * @property integer $uid 用户id
 * @property string $amount 签到奖励
 * @property string $sign_date 签到日期
 * @property string $sign_time 签到时间
 * @property integer $create_time 
 * @property integer $del_time
 */
class UserSignRecords extends BaseModel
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
    protected $table = 'user_sign_records';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = false;
    
    protected $deleteTime = 'del_time';
    
}
