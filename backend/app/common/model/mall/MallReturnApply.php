<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_return_apply 退货申请表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property string $username 用户编号
 * @property integer $order_id 订单ID
 * @property string $order_sn 订单编号
 * @property integer $shop_id 店铺ID
 * @property integer $return_type 退货类型（1仅退款 2退货退款）
 * @property string $return_amount 申请退款金额
 * @property string $return_reason 退货原因
 * @property string $return_desc 退货描述
 * @property string $return_images 退货凭证图片（JSON格式）
 * @property integer $status 审核状态（0待处理 1待退货 2待退款 3退款中 4已完成 5已拒绝 6已取消）
 * @property integer $is_manual_refund 是否需人工退款（0否 1是：扫码支付等无法原路退回，需人工打款）
 * @property integer $admin_id 审核管理员ID
 * @property string $admin_name 审核管理员姓名
 * @property integer $audit_time 审核时间
 * @property integer $refund_time 退款时间
 * @property integer $create_time 申请时间
 * @property integer $update_time 更新时间
 */
class MallReturnApply extends BaseModel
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
    protected $table = 'mall_return_apply';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * 字段类型声明。return_address 为 MySQL JSON 列，think-orm v4 会自动解码为数组，
     * 导致 ReturnService 中 json_decode($info['return_address']) 传入数组而 TypeError。
     * 声明为 string 关闭自动解码，兼容既有 json_decode 逻辑。
     */
    protected $type = [
        'return_address' => 'string',
    ];

    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getReturnImagesAttr($val)
    {
        if (!$val) {
            return null;
        }
        $valArr = getFilesAttr($val);
        if(count($valArr) === count($valArr, 1)) {
            $returnArr[] = $valArr;
            return $returnArr;
        }else{
            return $valArr;
        }
    }

    /**
     * 关联退货商品
     */
    public function returnGoods()
    {
        return $this->hasMany(MallReturnGoods::class, 'return_id', 'id');
    }
    
    /**
     * 关联退货物流
     */
    public function returnExpress()
    {
        return $this->hasOne(MallReturnExpress::class, 'return_id', 'id');
    }
    
    /**
     * 关联退货审核记录
     */
    public function returnAudit()
    {
        return $this->hasMany(MallReturnAudit::class, 'return_id', 'id');
    }
}
