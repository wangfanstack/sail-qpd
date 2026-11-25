<?php

namespace app\common\model\pay;

use app\common\model\BaseModel;

/**
 * pay_refund_record 支付退款记录
 * @property integer $id (主键)
 * @property integer $pay_record_id 支付记录id
 * @property string $refund_id 【平台支付退款号】 外部平台支付退款号
 * @property string $transaction_id 【平台支付订单号】 外部平台支付交易订单号
 * @property string $out_refund_no 【退款单号】 系统内部的退款单号
 * @property string $out_trade_no 【订单号】 原支付交易对应的系统内部订单号
 * @property string $amount_total 【订单金额】订单总金额，单位为元
 * @property string $amount_refund 【退款金额】退款金额，单位为元
 * @property string $refund_fee 【手续费退款金额】 手续费退款金额，单位为元
 * @property string $channel 退款渠道
ORIGINAL: 原路退款
BALANCE: 退回到余额
OTHER_BALANCE: 原账户异常退到其他余额账户
OTHER_BANKCARD: 原银行卡异常退到其他银行卡
数组参数【pay_refund_channel】
 * @property string $currency 【退款币种】目前只支持人民币：CNY
 * @property string $status 【退款状态】
SUCCESS: 退款成功
CLOSED: 退款关闭
PROCESSING: 退款处理中
ABNORMAL: 退款异常
数组参数【pay_refund_status】
 * @property integer $success_time 退款成功时间
 * @property integer $create_time 退款受理时间
 * @property integer $update_time 
 * @property integer $del_time
 */
class PayRefundRecord extends BaseModel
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
    protected $table = 'pay_refund_record';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
