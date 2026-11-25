<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_chapter 课程章节表
 * @property integer $id (主键)
 * @property integer $course_id 课程ID
 * @property string  $title 章节标题
 * @property integer $sort 排序
 * @property integer $is_trial （已废弃）章节级试看标记
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class CourseChapter extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'course_chapter';
    protected $pk = 'id';
}
