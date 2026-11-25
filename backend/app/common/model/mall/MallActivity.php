<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_activity 商城活动主表
 * @property integer $id 主键
 * @property integer $type 活动类型【1=买商品送积分（首期），2=买礼包送积分，3=学习课程送积分】
 * @property string $name 活动名称（作为积分流水来源标记）
 * @property integer $start_time 有效期开始时间（毫秒时间戳）
 * @property integer $end_time 有效期结束时间（毫秒时间戳）
 * @property integer $status 状态【0=禁用、1=启用】
 * @property integer $sort 排序
 * @property integer $max_participation 最大参与人次上限（0=不限）
 * @property string $remark 备注
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallActivity extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'mall_activity';
    protected $pk = 'id';

    /** 活动类型：买礼包送积分（订单结算发分 order_settle） */
    const TYPE_BUY_GIFT_POINT = 2;

    /**
     * 活动类型：学习课程送积分
     * 触发链路 learn_settle：分销员完成培训（全部启用开班课学完，user_distributor.status 2→3）时，
     * 按其已购礼包在活动中的配置（取积分数额最高一档）发放，全局每位用户只发一次。
     */
    const TYPE_LEARN_POINT = 3;

    /** 状态 */
    const STATUS_OFF = 0;
    const STATUS_ON = 1;

    /** 最大参与人次：0=不限 */
    const UNLIMITED_PARTICIPATION = 0;

    /** 活动类型映射（高扩展，新增类型在此登记） */
    const TYPE_MAP = [
        self::TYPE_BUY_GIFT_POINT => '买礼包送积分',
        self::TYPE_LEARN_POINT => '学习课程送积分',
    ];

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_OFF => '禁用',
        self::STATUS_ON => '启用',
    ];

    /**
     * 判断是否处于有效期且启用
     * @param int $now 当前毫秒时间戳
     * @return bool
     */
    public function isValid(int $now): bool
    {
        return $this['status'] == self::STATUS_ON
            && $this['start_time'] <= $now
            && $this['end_time'] >= $now
            && empty($this['del_time']);
    }

    /**
     * 自动结束活动（达到参与人次上限时调用）
     * @param int $activityId
     * @return bool
     */
    public static function autoClose(int $activityId): bool
    {
        $model = new static();
        $result = $model->where('id', $activityId)
            ->where('status', self::STATUS_ON)
            ->whereNull('del_time')
            ->save(['status' => self::STATUS_OFF, 'update_time' => msectime()]);
        return $result !== false;
    }
}
