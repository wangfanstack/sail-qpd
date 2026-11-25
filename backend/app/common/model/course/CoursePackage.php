<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_package 课程包表
 * @property integer $id (主键)
 * @property string  $name 课程包名称
 * @property string  $cover_image 封面（OSS 相对路径）
 * @property float   $price 价格
 * @property integer $goods_id 关联商品ID（mall_goods.id，0=未关联）
 * @property integer $status 上架状态【1=上架、0=下架】
 * @property integer $course_count 关联课程数
 * @property string  $description 简介
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class CoursePackage extends BaseModel
{
    /** 上架 */
    const STATUS_ON = 1;
    /** 下架 */
    const STATUS_OFF = 0;

    protected $connection = 'mysql';
    protected $table = 'course_package';
    protected $pk = 'id';
}
