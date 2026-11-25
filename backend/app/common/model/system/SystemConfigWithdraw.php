<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_config_withdraw 提现参数设置表
 * @property integer $id (主键)
 * @property integer $status 提币开关(0关、1开)
 * @property integer $coin_id 系统币种id(主键)
 * @property string $with_fee 提币手续费率
 * @property string $with_fee_min 最低手续费
 * @property string $with_min 提币最小额
 * @property string $with_bei 提币倍数(0不限)
 * @property string $with_max 最大允许提现额
 * @property string $with_max_per 最大允许提现百分比(%),0表示不限制
 * @property string $with_auto_max 最大自动审核提币数额
 * @property string $start_time 允许提现开始时间
 * @property string $end_time 允许提现结束时间
 * @property integer $day_type 限制提现日类型(0不限，1按周，2按月)
 * @property string $day 字符串列出号数或周几，用逗号隔开
 * @property integer $space 提币间隔N小时
 * @property integer $create_time 创建日期
 * @property integer $update_time 修改日期
 */
class SystemConfigWithdraw extends BaseModel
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
    protected $table = 'system_config_withdraw';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'coin_id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = false;
    
}
