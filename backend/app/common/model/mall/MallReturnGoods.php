<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_return_goods 退货商品表
 * @property integer $id (主键)
 * @property integer $return_id 退货申请ID
 * @property integer $order_goods_id 订单商品ID
 * @property integer $goods_id 商品ID
 * @property string $goods_name 商品名称
 * @property integer $goods_sku_id 商品SKU ID
 * @property string $sku_attr SKU属性
 * @property string $goods_image 商品图片
 * @property integer $return_quantity 退货数量
 * @property string $unit_price 商品单价
 * @property string $total_price 商品总价
 * @property integer $status 状态（0待处理 1已退款 2已退货）
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 */
class MallReturnGoods extends BaseModel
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
    protected $table = 'mall_return_goods';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    /**
     * 关联退货申请
     */
    public function returnApply()
    {
        return $this->belongsTo(MallReturnApply::class, 'return_id', 'id');
    }

    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getGoodsImageAttr($val)
    {
        return getFilesAttr($val);
    }
}
