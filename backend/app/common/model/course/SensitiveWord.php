<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_sensitive_word 课程敏感词表
 * @property integer $id (主键)
 * @property string  $word 敏感词
 * @property integer $status 状态【1=启用、0=停用】
 * @property integer $create_time
 * @property integer $del_time
 */
class SensitiveWord extends BaseModel
{
    /** 启用 */
    const STATUS_ENABLED = 1;
    /** 停用 */
    const STATUS_DISABLED = 0;

    protected $connection = 'mysql';
    protected $table = 'course_sensitive_word';
    protected $pk = 'id';
}
