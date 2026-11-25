<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_comment_image 课程评论图片表（单条评论≤3张）
 * @property integer $id (主键)
 * @property integer $comment_id 评论ID
 * @property string  $image 图片（OSS 相对路径）
 * @property integer $sort 排序
 * @property integer $create_time
 */
class CourseCommentImage extends BaseModel
{
    /** 单条评论最多图片数 */
    const MAX_PER_COMMENT = 3;

    protected $connection = 'mysql';
    protected $table = 'course_comment_image';
    protected $pk = 'id';
}
