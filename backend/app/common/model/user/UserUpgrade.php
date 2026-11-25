<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_upgrade 用户级别变动表
 * @property integer $id (主键)
 * @property integer $uid 用户uid
 * @property string $username 用户编号
 * @property integer $type 级别类型(1用户级别 2礼包级别 3卡牌级别)
 * @property integer $level 变动前级别
 * @property integer $hlevel 变动后级别
 * @property integer $act_type 操作类型(0自动晋级 1后台更改)
 * @property mixed $act_uid 操作者uid
 * @property string $about 备注
 * @property integer $create_time 创建时间
 * @property integer $update_time 编辑时间
 * @property integer $del_time 删除时间(0未删除)
 */
class UserUpgrade extends BaseModel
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
    protected $table = 'user_upgrade';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
