<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * user_course_browse 课程浏览记录表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $browse_time 最近浏览时间（毫秒）
 * @property integer $create_time
 * @property integer $del_time
 */
class UserCourseBrowse extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'user_course_browse';
    protected $pk = 'id';
}
