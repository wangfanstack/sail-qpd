<?php

namespace app\common\model\pay;

use app\common\model\BaseModel;

/**
 * pay_offline_record 线下收款记录
 * @property integer $id (主键)
 * @property integer $uid 用户Id
 * @property string $username 用户编号
 * @property string $pv pv值
 * @property string $amount 收款金额
 * @property string $remarks 备注
 * @property integer $create_time 
 * @property integer $update_time 
 * @property integer $del_time
 */
class PayOfflineRecord extends BaseModel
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
    protected $table = 'pay_offline_record';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = 'del_time';
    
}
