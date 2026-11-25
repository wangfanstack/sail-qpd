<?php

namespace app\common\model;

use app\common\model\BaseModel;

/**
 * virtual_user 虚拟用户表
 * @property integer $id (主键)
 * @property string $username 用户名(X+7位随机数字，全局唯一)
 * @property string $nick_name 昵称(ykid_+7位随机字符串)
 * @property string $head_img 头像
 * @property integer $status 状态(1启用 0禁用)
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class VirtualUser extends BaseModel
{
    protected $connection = 'mysql';

    protected $table = 'virtual_user';

    protected $pk = 'id';
}
