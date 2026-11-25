<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * user_course_benefit 课程权益表（购买/兑换/分销开通 统一收敛）
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $course_id 课程ID
 * @property string  $source 来源【buy=购买、redeem=兑换、distributor=分销开通】
 * @property string  $source_sn 来源单号
 * @property integer $package_id 快照课程包ID
 * @property string  $package_snapshot 课程包快照 JSON
 * @property integer $status 权益状态【1=有效、0=失效（回收）】
 * @property integer $expire_time 过期时间（毫秒，0=永久）
 * @property integer $create_time 生效时间（毫秒）
 * @property integer $update_time
 * @property integer $del_time
 */
class UserCourseBenefit extends BaseModel
{
    /** 来源：购买 */
    const SOURCE_BUY = 'buy';
    /** 来源：兑换 */
    const SOURCE_REDEEM = 'redeem';
    /** 来源：分销开通 */
    const SOURCE_DISTRIBUTOR = 'distributor';
    /** 来源：免费（免费课访问即自动授权） */
    const SOURCE_FREE = 'free';

    /** 来源映射 */
    const SOURCE_MAP = [
        self::SOURCE_BUY         => '单独购买',
        self::SOURCE_REDEEM      => '兑换',
        self::SOURCE_DISTRIBUTOR => '分销开通',
        self::SOURCE_FREE        => '免费',
    ];

    /** 有效 */
    const STATUS_VALID = 1;
    /** 失效（回收） */
    const STATUS_INVALID = 0;

    protected $connection = 'mysql';
    protected $table = 'user_course_benefit';
    protected $pk = 'id';
}
