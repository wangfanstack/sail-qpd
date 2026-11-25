<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_bank 
 * @property integer $id (主键)
 * @property string $name 名称
 * @property string $full_cn 中文全称
 * @property string $full_en 英文全称
 * @property string $code 机构编码
 * @property string $type 机构类型
0：开发性金融机构
1：政策性银行
2：国有大型商业银行
3：股份制商业银行
4：城市商业银行
 * @property integer $create_time 
 * @property integer $update_time 
 * @property integer $del_time
 */
class SystemBank extends BaseModel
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
    protected $table = 'system_bank';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
