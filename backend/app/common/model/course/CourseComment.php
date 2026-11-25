<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_comment 课程评论表（先审后发）
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property integer $score 评分（1~5 星）
 * @property string  $content 评论内容（≤500字）
 * @property integer $status 审核状态【0=审核中、1=审核通过、2=审核未通过】
 * @property integer $audit_time 审核时间（毫秒）
 * @property integer $create_time 发表时间（毫秒）
 * @property integer $update_time
 * @property integer $del_time 删除标记（仅本人可删）
 */
class CourseComment extends BaseModel
{
    /** 审核中 */
    const STATUS_PENDING = 0;
    /** 审核通过 */
    const STATUS_PASS = 1;
    /** 审核未通过 */
    const STATUS_REJECT = 2;

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_PENDING => '审核中',
        self::STATUS_PASS    => '审核通过',
        self::STATUS_REJECT  => '审核未通过',
    ];

    /** 评分下限 */
    const SCORE_MIN = 1;
    /** 评分上限 */
    const SCORE_MAX = 5;

    /** 内容最大长度 */
    const CONTENT_MAX_LEN = 500;

    protected $connection = 'mysql';
    protected $table = 'course_comment';
    protected $pk = 'id';
}
