<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_login_log 后台登录记录表
 * @property integer $id (主键)
 * @property integer $login_id 
 * @property string $login_code 登录账号
 * @property string $login_ip 
 * @property integer $active 登录状态（0已登录、1正常退出、2非正常退出、3系统冻结强制退出）
 * @property mixed $token 登录状态识别码（唯一）
 * @property string $about 
 * @property integer $expire 登录过期时间
 * @property integer $exit_time 退出登录时间
 * @property string $last_login_ip 上次登录ip
 * @property integer $last_login_time 上次登录时间
 * @property integer $create_time
 */
class UserLoginLog extends BaseModel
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
    protected $table = 'user_login_log';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
