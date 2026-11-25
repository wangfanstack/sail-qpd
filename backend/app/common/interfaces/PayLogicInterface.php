<?php

namespace app\common\interfaces;

use app\common\service\CHttpResponse;

interface PayLogicInterface
{
    /**
     * 支付方式（返回支付金额或其他附加参数）
     * @param $uid
     * @param $orderSn /订单编号
     * @param $params /额外附加参数
     * @return CHttpResponse [finish=支付金额]
     */
    public function payment($uid, $orderSn, $params): CHttpResponse;

    /**
     * 支付之前
     * @param $uid
     * @param $payment /支付方式 二维多个支付方式 [[payment,finish,amount]]
     * @param $orderSn /订单编号
     * @param $params /额外附加参数
     * @return CHttpResponse [fromId:订单id或订单编号，pay_amount:订单应付总额(固定，礼包分期=订金+尾款+普通子单)，stage_amount:本次实付金额(礼包分期=订金/尾款，普通订单=pay_amount)，subject：类型，goods_name：商品名称，is_merge:是否是合并订单]
     */
    public function before($uid, $payment, $orderSn, $params): CHttpResponse;

    /**
     * 支付之后（支付成功）
     * @param $uid
     * @param $payment /支付方式 二维多个支付方式 [[payment,finish,amount]]
     * @param $orderSn /订单编号
     * @param $params /额外附加参数
     * @return CHttpResponse
     */
    public function after($uid, $payment, $orderSn, $params): CHttpResponse;

    /**
     * 支付成功（禁止开启事务）
     * @param $uid
     * @param $payment /支付方式 二维多个支付方式 回调是二维一个 [[payment,finish,amount]]
     * @param $orderSn /订单编号
     * @param $payAmount /支付金额 或 折扣后金额
     * @param $checkResult /支付检查 {status:0账户、1杉德，rate:汇率，payMoney:实际金额}
     * @return CHttpResponse
     */
    public function success($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse;

    /**
     * 支付失败（禁止开启事务）
     * @param $uid
     * @param $payment /支付方式 二维多个支付方式 [[payment,finish,amount]]
     * @param $orderSn /订单编号
     * @param $payAmount /支付金额 或 折扣后金额
     * @param $checkResult /支付检查 {status:0账户、1杉德，rate:汇率，payMoney:实际金额}
     * @return CHttpResponse
     */
    public function failed($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse;

    /**
     * @param int $uid
     * @param string $orderSn
     * @return mixed
     */
    public function refund(int $uid, string $orderSn);

    /**
     * @param $fromId /来源ID
     * @param $payRecordInfo /支付记录信息
     * @return CHttpResponse [uid:用户id，order_sn:订单编号]
     */
    public function callback($fromId, $payRecordInfo): CHttpResponse;
}