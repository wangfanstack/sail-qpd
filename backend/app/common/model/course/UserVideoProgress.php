<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * user_video_progress 视频级学习进度表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $video_id 视频ID
 * @property integer $watched_duration 已学时长（秒）
 * @property integer $position 断点位置（秒）
 * @property integer $last_position 最近位置（秒）
 * @property integer $status 视频级状态【0=未开始、1=学习中、2=完成】
 * @property integer $finish_time 完成时间（毫秒）
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class UserVideoProgress extends BaseModel
{
    /** 未开始 */
    const STATUS_NOT_STARTED = 0;
    /** 学习中 */
    const STATUS_LEARNING = 1;
    /** 完成 */
    const STATUS_COMPLETED = 2;

    protected $connection = 'mysql';
    protected $table = 'user_video_progress';
    protected $pk = 'id';
}
