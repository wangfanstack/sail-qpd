<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_config_array_lng 数组参数配多语言扩展表
 * @property string $lang 语言(主键)
 * @property integer $type_id 关联配置ID【关联system_config_array表ID】(主键)
 * @property mixed $value 参数值
 */
class SystemConfigArrayLng extends BaseModel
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
    protected $table = 'system_config_array_lng';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'type_id';

    /**
     * value 字段为 MySQL JSON 列。think-orm v4 会自动解码为数组，
     * 导致 ConfigArrayService 中 json_decode($info['value']) 传入数组而 TypeError。
     * 声明为 string 关闭自动解码，兼容既有 json_decode 逻辑。
     */
    protected $type = [
        'value' => 'string',
    ];

}
