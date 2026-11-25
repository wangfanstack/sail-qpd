<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_order_virtual_code 虚拟商品订单兑换码表
 * 虚拟商品/礼包虚拟子项支付成功后即时生成；后台「一键同步」可幂等补发。
 * @property integer $id (主键)
 * @property integer $order_id 订单ID(mall_order.id)
 * @property string $order_sn 订单编号
 * @property integer $order_goods_id 订单商品行ID(mall_order_goods.id, 0=无关联行)
 * @property integer $goods_id 商品ID(虚拟商品或礼包子虚拟商品)
 * @property string $goods_name 商品名称快照
 * @property string $code 兑换码
 * @property integer $status 兑换码状态(0有效/1已使用/2已作废)
 * @property string $action 核销动作标识(virtual_code_redeem 配置快照)
 * @property integer $used_time 使用时间
 * @property integer $expire_time 过期时间(0=不过期)
 * @property integer $create_time
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallOrderVirtualCode extends BaseModel
{
    /** 兑换码状态：有效 */
    const STATUS_VALID = 0;
    /** 兑换码状态：已使用 */
    const STATUS_USED = 1;
    /** 兑换码状态：已作废 */
    const STATUS_VOIDED = 2;

    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'mall_order_virtual_code';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
}
