<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_admin_login_log 后台登录记录表
 * @property integer $id (主键)
 * @property integer $admin_id 管理员id
 * @property string $username 管理员账号
 * @property integer $role_id 登录角色ID
 * @property string $login_ip 登录ip
 * @property integer $active 登录状态（0已登录、1正常退出、2非正常退出）
 * @property integer $expire 有效期(秒)
 * @property integer $last_login_time 上次登录时间
 * @property string $last_login_ip 上次登录IP
 * @property string $token 登录Token值
 * @property string $about 
 * @property integer $exit_time 退出登录时间
 * @property integer $create_time 创建时间
 */
class SystemAdminLoginLog extends BaseModel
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
    protected $table = 'system_admin_login_log';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = false;
    
    protected $deleteTime = false;
    
}
