<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_node 用户节点关系表【备用】
 * @property integer $uid 用户id(主键)
 * @property string $username 用户编号
 * @property integer $father_id 父节点id
 * @property string $father_name 父节点编号
 * @property integer $area 区域位置【1-x】
 * @property integer $layer 层
 * @property string $fa_path 节点路径
 * @property integer $child 节点人数(最多x人)
 * @property integer $team_num 团队累计人数
 * @property integer $node_time 排网时间
 * @property integer $del_time 删除时间(0未删除)
 */
class UserNode extends BaseModel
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
    protected $table = 'user_node';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'uid';
    
}
