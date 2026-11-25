<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_order 课程订单表（独立于商城实物订单）
 * @property integer $id (主键)
 * @property string  $order_sn 课程订单号
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property string  $course_name 课程名称（快照）
 * @property float   $price 课程原价（快照）
 * @property float   $pay_amount 实付金额
 * @property integer $pay_type 支付方式
 * @property integer $pay_time 支付时间（毫秒）
 * @property integer $status 订单状态【0=待支付、1=已支付、2=已取消、3=已关闭】
 * @property integer $close_time 关闭时间（毫秒）
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class CourseOrder extends BaseModel
{
    /** 待支付 */
    const STATUS_PENDING = 0;
    /** 已支付 */
    const STATUS_PAID = 1;
    /** 已取消 */
    const STATUS_CANCELLED = 2;
    /** 已关闭（超时） */
    const STATUS_CLOSED = 3;

    /**
     * 订单超时关闭时长（毫秒）：30 分钟。
     * 后台驳回支付凭据时按此顺延 close_time，保证用户有时间重新支付/重新发起线下支付。
     */
    const ORDER_TIMEOUT_MS = 30 * 60 * 1000;

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_PENDING   => '待支付',
        self::STATUS_PAID      => '已支付',
        self::STATUS_CANCELLED => '已取消',
        self::STATUS_CLOSED    => '已关闭',
    ];

    protected $connection = 'mysql';
    protected $table = 'course_order';
    protected $pk = 'id';
}
