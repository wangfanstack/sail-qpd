<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_total 用户统计表
 * @property integer $uid (主键)
 * @property string $username 用户名
 * @property string $income 总收益
 * @property string $income_today 今日收益
 * @property string $income_yesterday 昨日收益
 * @property string $self_amount 个人业绩
 * @property string $team_amount 双轨团队业绩【不含自己】【备用】
 * @property string $total_amount 双轨团队业绩【含自己】【备用】
 * @property string $re_amount 直推业绩
 * @property string $re_team_amount 推荐团队业绩【不含自己】
 * @property string $re_team_total 推荐团队业绩【含自己】
 * @property integer $create_time 提交时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class UserTotal extends BaseModel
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
    protected $table = 'user_total';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'uid';
    
}
