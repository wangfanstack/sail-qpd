<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_learn_log 学习真实时长明细表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $video_id 视频ID
 * @property integer $duration_seconds 增量真实观看时长（秒）
 * @property integer $report_time 上报时间（毫秒）
 * @property integer $create_time
 * @property integer $del_time
 */
class CourseLearnLog extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'course_learn_log';
    protected $pk = 'id';
}
