<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_config_recharge 充值参数设置表
 * @property integer $id Id(主键)
 * @property integer $type 充值方式(0银行卡，1微信线上，2支付宝线上，3微信线下，4支付宝线下)【配置recharge_type】
 * @property integer $coin_id 充值币种id
 * @property string $coin_rate 充值币种=>人民币的汇率
 * @property integer $status 充值开关(0关、1开)
 * @property string $recharge_fee 手续费率【备用】
 * @property string $recharge_fee_min 最低手续费【备用】
 * @property string $recharge_min 单笔最少
 * @property string $recharge_bei 充值倍数(0不限)
 * @property string $recharge_max 单笔最多
 * @property integer $create_time 创建日期
 * @property integer $update_time 修改日期
 */
class SystemConfigRecharge extends BaseModel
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
    protected $table = 'system_config_recharge';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = false;
    
}
