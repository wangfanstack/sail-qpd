<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_package_course 课程包-课程关联表
 * @property integer $id (主键)
 * @property integer $package_id 课程包ID
 * @property integer $course_id 课程ID
 * @property integer $sort 排序
 * @property integer $create_time
 * @property integer $del_time
 */
class CoursePackageCourse extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'course_package_course';
    protected $pk = 'id';
}
