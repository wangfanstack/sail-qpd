<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_activity_goods 活动-商品关联表
 * @property integer $id 主键
 * @property integer $activity_id 活动ID
 * @property integer $goods_id 商品礼包ID（仅礼包可参与，商品类型重构后按 mall_goods.is_gift=1 判定）
 * @property string $goods_name 冗余商品名称
 * @property integer $coin_id 赠送币种ID（首期固定消费积分=2）
 * @property float $point 赠送积分数
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallActivityGoods extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'mall_activity_goods';
    protected $pk = 'id';

    /**
     * 历史商品类型枚举：商品礼包
     * 注意：商品类型重构后礼包不再占用 mall_goods.type（已迁移为 type=0 + is_gift=1），
     * 商品侧判定请统一使用 is_gift=1；该常量仅保留用于订单 goods_type 的历史数据口径兼容。
     */
    const GOODS_TYPE_GIFT = 2;

    /**
     * 历史商品类型枚举：算力礼包（购买/结算流程同商品礼包 goods_type=2，PV 参与礼包等级烧伤；支付成功订单状态直接置 5）
     * 同上：新语义已并入礼包壳 is_gift=1，仅订单历史数据口径使用。
     */
    const GOODS_TYPE_CALC_POWER = 3;

    /** 所有参与"礼包等级烧伤"的历史订单商品类型集合（礼包 2 + 算力礼包 3），仅订单 goods_type 口径使用 */
    const GIFT_BURN_TYPES = [self::GOODS_TYPE_GIFT, self::GOODS_TYPE_CALC_POWER];

    /** 默认赠送币种：消费积分 */
    const DEFAULT_COIN_ID = 2;
}
