<?php

namespace app\common\model\message;

use app\common\model\BaseModel;

/**
 * message_type 留言类型表
 * @property integer $id (主键)
 * @property string $lang 语言类型
 * @property string $type_name 反馈类型
 * @property integer $create_time 添加时间
 * @property integer $update_time 修改时间
 * @property integer $del_time 删除时间(0未删除)
 */
class MessageType extends BaseModel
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
    protected $table = 'message_type';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
