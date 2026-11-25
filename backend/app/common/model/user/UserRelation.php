<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_relation 用户推荐关系表
 * @property integer $uid 用户ID(主键)
 * @property string $username 用户名
 * @property integer $referral_id 推荐人id
 * @property string $referral_name 推荐人用户名
 * @property integer $dai 代数
 * @property mixed $re_path 推荐代数
 * @property integer $re_num 累计推荐人数
 * @property integer $re_team_num 推荐关系累计人数
 * @property integer $re_act_num 有效推荐人数
 * @property integer $re_act_team_num 推荐关系累计有效人数
 * @property integer $is_max 是否是上级推荐人的大区【0否 1是】
 * @property integer $max_site_uid 下级大区uid
 * @property string $max_site_amount 下级大区业绩累计
 * @property integer $network_time 排网时间
 * @property integer $update_time 
 * @property integer $del_time
 */
class UserRelation extends BaseModel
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
    protected $table = 'user_relation';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'uid';
    
}
