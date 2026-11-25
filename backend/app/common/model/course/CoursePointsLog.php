<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_points_log 学习积分明细表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $points 本次发放学习积分
 * @property integer $coin_id 币种ID
 * @property string  $type 来源类型（course=学习积分）
 * @property integer $status 状态【1=成功、0=失败】
 * @property integer $create_time
 * @property integer $del_time
 */
class CoursePointsLog extends BaseModel
{
    /** 成功 */
    const STATUS_SUCCESS = 1;
    /** 失败 */
    const STATUS_FAIL = 0;

    /** 来源类型 */
    const TYPE_COURSE = 'course';

    protected $connection = 'mysql';
    protected $table = 'course_points_log';
    protected $pk = 'id';
}
