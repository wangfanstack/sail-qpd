<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_config_array 数组参数配制表
 * @property integer $id (主键)
 * @property string $field 参数名
 * @property string $name 参数别名
 * @property mixed $value 参数值
 * @property integer $create_time 添加时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class SystemConfigArray extends BaseModel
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
    protected $table = 'system_config_array';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * value 字段为 MySQL JSON 列。think-orm v4 会自动解码为数组，
     * 导致 ConfigArrayService 中 json_decode($info['value']) 传入数组而 TypeError。
     * 声明为 string 关闭自动解码，兼容既有 json_decode 逻辑。
     */
    protected $type = [
        'value' => 'string',
    ];

}
