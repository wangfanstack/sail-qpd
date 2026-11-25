<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_order 订单表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property string $username 用户编号
 * @property string $order_sn 订单编号
 * @property string $identifier 识别码
 * @property integer $shop_id 店铺ID
 * @property string $merge_order_no 合并订单号(多商家模式下用来支付)
 * @property string $area_code 专区代码【关联area表code】
 * @property string $shipping_name 收货人姓名
 * @property string $shipping_tel 收货人电话
 * @property string $shipping_area 收货人地区编码
 * @property string $shipping_address 收货人地址
 * @property string $shipping_house 楼栋门牌号
 * @property integer $goods_type 商品类型快照（新订单：0普通/1虚拟；历史订单：2商品礼包/3算力礼包）
 * @property integer $is_gift 是否礼包订单【0否 1是(独立标识，取代goods_type∈{2,3}判定)】
 * @property integer $gift_id 所购礼包ID(is_gift=1时有值)
 * @property integer $need_shipping 是否需要收货地址/物流【1需(含普通商品) 0纯虚拟】
 * @property integer $quantity 总数量
 * @property integer $ship_quantity 已发货总数量
 * @property integer $refund_quantity 已退款总数量
 * @property string $total 商品总金额
 * @property string $de_coupon 使用优惠券抵扣金额
 * @property string $de_points 使用积分抵扣金额【预留】
 * @property string $de_reduce 使用满减金额【订单商品所有包含满减商品达到条件后可优惠的金额】
 * @property integer $postage_type 运费模式【0免邮费、1按运费模板收取、2到付】
 * @property string $postage 运费金额
 * @property string $finish 实付金额【商品总金额-优惠券抵扣-积分抵扣-满减金额+邮费】
 * @property string $remarks 留言
 * @property integer $status 订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货 5已完成）
 * @property integer $status_cx 取消状态（0未取消 1用户取消 2后台取消 3超时取消 4未成团取消）
 * @property integer $status_re 退款状态（0未退款 1退款中 2已退款 3退款失败）
 * @property float $deposit_amount 礼包订金金额
 * @property float $balance_amount 礼包尾款金额
 * @property integer $paid_stage 已付阶段（0未付 1已付订金 2已付清）
 * @property integer $pay_time 付款时间
 * @property integer $ship_time 发货时间
 * @property integer $rec_time 收货时间
 * @property integer $cancel_time 取消时间
 * @property integer $create_time 购买时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallOrder extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'mall_order';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
