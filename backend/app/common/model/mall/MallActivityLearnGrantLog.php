<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_activity_learn_grant_log 学习课程送积分台账
 *
 * 与 mall_activity_grant_log（订单维度）的区别：
 *  - 本表无订单维度，由「分销员完成培训（user_distributor.status 2→3）」触发；
 *  - 唯一键为 uk_uid(uid)：该类型活动（type=3，触发链路 learn_settle）全局每位用户只成功发放一次；
 *  - status=2 为失败记录（含 err_msg），后台可「重新发放」重试。
 *
 * @property integer $id 主键
 * @property integer $activity_id 活动ID
 * @property string $activity_name 冗余活动名称
 * @property integer $uid 获赠用户ID
 * @property string $username 冗余用户编号
 * @property integer $goods_id 命中并发放的礼包商品ID
 * @property string $goods_name 冗余礼包商品名称
 * @property integer $coin_id 发放币种ID
 * @property float $point 实际发放积分数额
 * @property integer $status 状态【1=成功、2=失败】
 * @property string $err_msg 失败原因
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallActivityLearnGrantLog extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'mall_activity_learn_grant_log';
    protected $pk = 'id';

    /** 发放成功 */
    const STATUS_SUCCESS = 1;
    /** 发放失败（待重试） */
    const STATUS_FAIL = 2;

    const STATUS_MAP = [
        self::STATUS_SUCCESS => '成功',
        self::STATUS_FAIL => '失败',
    ];
}
