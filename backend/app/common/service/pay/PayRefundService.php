<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/8
 * Time: 16:37
 */

namespace app\common\service\pay;

use app\common\model\pay\PayRefundRecord;

class PayRefundService
{
    protected $model;

    const REFUND_CLOSED = 'CLOSED'; // 退款关闭
    const REFUND_SUCCESS = 'SUCCESS'; // 退款成功
    const REFUND_PROCESSING = 'PROCESSING'; // 退款处理中
    const REFUND_ABNORMAL = 'ABNORMAL'; // 退款异常

    public function __construct()
    {
        $this->model = new PayRefundRecord();
    }

    public function getRefundAmountInfoById(int $payId)
    {
        $model = $this->model->where('pay_record_id', $payId);
        $subModel = clone $model;
        $subQuery = $subModel->where('status', self::REFUND_SUCCESS)->field('sum(amount_refund) as amount_refund_total')->buildSql();
        $field = "amount_total,{$subQuery} as amount_refund_total";
        $info = $model->field($field)->find();
        if (empty($info)) {
            return false;
        }
        $result = [
            'amount_total' => floatval($info['amount_total']),
            'amount_refund_total' => floatval($info['amount_refund_total']),
        ];
        return $result;
    }
}