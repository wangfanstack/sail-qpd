<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_config_transfer 内部转账参数设置表
 * @property integer $id (主键)
 * @property integer $coin_id 系统币种id(主键)
 * @property integer $status 转账开关(0关、1开)
 * @property string $trans_fee 手续费率
 * @property string $trans_fee_min 最低手续费
 * @property string $trans_min 单笔最少
 * @property string $trans_bei 转账倍数(0不限)
 * @property string $trans_max 单笔最多
 * @property integer $space 两笔转账间隔N小时
 * @property integer $create_time 创建日期
 * @property integer $update_time 修改日期
 */
class SystemConfigTransfer extends BaseModel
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
    protected $table = 'system_config_transfer';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'coin_id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = false;
    
}
