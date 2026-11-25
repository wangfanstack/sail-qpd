<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_order_goods 订单明细表
 * @property integer $id (主键)
 * @property integer $order_id 关联order表ID
 * @property integer $goods_id 关联goods表ID
 * @property string $goods_name 商品名称
 * @property string $goods_image 商品图片
 * @property integer $brand_id 品牌ID【关联brand表ID】
 * @property string $attr_title 属性标题
 * @property string $attr 属性
 * @property integer $sku_id 对应mall_goods_sku的ID
 * @property string $key 规格键名
 * @property string $key_name 规格键名中文
 * @property string $weight 重量(g)
 * @property string $bulk 体积(cm³)
 * @property integer $quantity 数量
 * @property integer $ship_quantity 已发货数量
 * @property integer $refund_quantity 已退款数量
 * @property string $refund_money 已退款金额
 * @property string $price 单价【销售价，如是专区商品则写入专区销售价】
 * @property string $market_price 原价【划线价】
 * @property string $cost_price 成本价【进货价】
 * @property mixed $area_field_value 专区商品扩展字段【冗余】
 * @property mixed $activity_field_value 活动规则扩展字段【冗余】
 * @property string $total 合计金额
 * @property string $de_coupon 使用优惠券抵扣金额【按合计金额分摊，不能大于合计金额】
 * @property string $de_points 使用积分抵扣金额【按合计金额分摊，不能大于合计金额】
 * @property string $de_reduce 满减金额【按合计金额分摊，不能大于合计金额】
 * @property string $finish 实际金额【合计金额-优惠券抵扣-积分抵扣-满减金额】
 * @property string $pv pv值【如是专区商品则写入专区PV值】
 * @property string $pv_value 总pv值【pv值*商品数量】
 * @property integer $from_id 来源id【记录特殊来源】
 * @property integer $combo_id 归属礼包ID【0=非礼包子项/父行本身】
 * @property integer $is_virtual 是否虚拟商品【1=type1】
 * @property integer $create_time
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallOrderGoods extends BaseModel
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
    protected $table = 'mall_order_goods';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

}
