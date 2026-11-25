<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_wx 用户关联微信公众号信息
 * @property integer $uid 用户id(主键)
 * @property string $openid 公众号openid
 * @property integer $subscribe 关注状态(0未关注，1已关注)
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 */
class UserWx extends BaseModel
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
    protected $table = 'user_wx';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'uid';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = false;
    
}
