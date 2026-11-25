<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_category 课程分类表
 * @property integer $id (主键)
 * @property string  $name 分类名称
 * @property string  $icon 分类图标（OSS 相对路径）
 * @property integer $sort 排序
 * @property integer $is_show 前台是否展示【1=展示、0=隐藏】
 * @property integer $status 状态【1=启用、0=禁用】
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class CourseCategory extends BaseModel
{
    /** 启用 */
    const STATUS_ENABLED = 1;
    /** 禁用 */
    const STATUS_DISABLED = 0;

    /** 展示 */
    const SHOW_ON = 1;
    /** 隐藏 */
    const SHOW_OFF = 0;

    protected $connection = 'mysql';
    protected $table = 'course_category';
    protected $pk = 'id';
}
