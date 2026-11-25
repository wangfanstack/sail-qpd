<?php

namespace app\common\model\pay;

use app\common\model\BaseModel;

/**
 * pay_record 支付记录表
 * @property integer $id (主键)
 * @property string $from_table 关联来源表【支付单对应来源表的表名】
 * @property string $from_id 关联来源表ID【表ID或合并订单单号，由is_merge字段决定】
 * @property integer $is_merge 是否为合并订单支付【0否、1是】
 * @property string $paycode 关键码【三方订单ID、标识码等关键字】
 * @property integer $payment 支付方式【对应payment_type表的coin_id字段】
 * @property mixed $payment_info 支付详情信息【json存流水号等支付信息】
 * @property string $channel 支付通道（fuyou、sander）
 * @property mixed $order_info 支付订单信息【json存组合订单等信息】
 * @property string $amount 支付金额
 * @property string $rate 支付汇率
 * @property string $finish 实际金额
 * @property string $about 备注
 * @property integer $status 支付状态【0待支付、1待审核、2已支付、3取消支付、4已退款、5审核失败】
 * @property integer $create_time 
 * @property integer $update_time 更新时间
 * @property integer $pay_time 实际支付时间(毫秒时间戳)
 * @property integer $del_time
 */
class PayRecord extends BaseModel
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
    protected $table = 'pay_record';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * @property integer $id (主键)
     * @property string $from_table 关联来源表
     * @property string $from_id 关联来源表ID（表ID或合并订单号）
     * @property integer $payment 支付方式（106=微信扫码，无法原路退回需人工打款）
     * @property string $paycode 关键码（三方订单ID、标识码）
     * @property integer $status 支付状态（0待支付 1待审核 2已支付 3取消支付 4已退款 5审核失败）
     * @property integer $is_manual_refund 是否已人工退款（0否 1是：线下人工打款完成，供财务对账；
     *                                     人工退款不改 status，status 保持已支付(2) 不变）
     * @property string $channel 支付通道
     */

    /**
     * 字段类型声明。
     * payment_info / order_info 均为 MySQL JSON 列。think-orm v4 会自动识别 JSON 列
     * 并在读取时 json_decode 为数组，导致既有 json_decode($info->payment_info) 逻辑传入
     * 数组而 TypeError。显式声明为 string 关闭自动解码，保持返回原始 JSON 字符串。
     */
    protected $type = [
        'payment_info' => 'string',
        'order_info'   => 'string',
    ];

}
