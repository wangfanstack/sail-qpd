<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * user_course_favorite 课程收藏表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $favorite_time 收藏时间（毫秒）
 * @property integer $create_time
 * @property integer $del_time
 */
class UserCourseFavorite extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'user_course_favorite';
    protected $pk = 'id';
}
