<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_config_transform 货币转换参数设置表
 * @property integer $id (主键)
 * @property integer $coin_id 来源币种id
 * @property integer $to_coin_id 目标币种id
 * @property string $coin_rate 汇率【来源=>目标，填0使用汇率表值】
 * @property integer $status 转换开关(0关、1开)
 * @property string $trans_fee 手续费率
 * @property string $trans_fee_min 最低手续费
 * @property string $trans_min 单笔最少
 * @property string $trans_bei 转换倍数(0不限)
 * @property string $trans_max 单笔最多
 * @property integer $create_time 创建日期
 * @property integer $update_time 修改日期
 */
class SystemConfigTransform extends BaseModel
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
    protected $table = 'system_config_transform';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = false;
    
}
