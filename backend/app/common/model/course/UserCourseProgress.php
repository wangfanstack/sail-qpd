<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * user_course_progress 用户课程学习进度表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $learned_duration 已学时长（秒）
 * @property integer $status 学习状态【0=未开始、1=学习中、2=已完成】
 * @property integer $finish_time 完成时间（毫秒时间戳）
 * @property integer $create_time
 * @property integer $update_time
 */
class UserCourseProgress extends BaseModel
{
    /** 未开始 */
    const STATUS_NOT_STARTED = 0;
    /** 学习中 */
    const STATUS_LEARNING = 1;
    /** 已完成 */
    const STATUS_COMPLETED = 2;

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_NOT_STARTED => '未开始',
        self::STATUS_LEARNING    => '学习中',
        self::STATUS_COMPLETED   => '已完成',
    ];

    protected $connection = 'mysql';
    protected $table = 'user_course_progress';
    protected $pk = 'id';
}
