<?php

namespace app\common\model;

use app\common\model\BaseModel;

/**
 * message 用户留言表
 * @property integer $id (主键)
 * @property integer $uid 用户id
 * @property string $username 
 * @property integer $message_type_id 关联留言类型表id
 * @property string $content 留言内容
 * @property integer $active 状态(0未回复，1已回复)
 * @property integer $is_read 阅读状态(0未读，1已读)
 * @property integer $read_time 阅读时间
 * @property integer $reply_time 回复时间
 * @property string $reply_content 回复内容
 * @property string $admin_code 回复管理员账号
 * @property string $reply_id 
 * @property integer $reply_read 回复信息阅读状态(0未读，1已读)
 * @property integer $reply_read_time 回复阅读时间
 * @property string $imgs 图片
 * @property integer $create_time 
 * @property integer $update_time 编辑时间
 * @property integer $del_time 删除时间(0未删除)
 */
class Message extends BaseModel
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
    protected $table = 'message';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
