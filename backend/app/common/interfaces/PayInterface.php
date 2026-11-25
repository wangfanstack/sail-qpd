<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/11
 * Time: 11:58
 */

namespace app\common\interfaces;

use app\common\exceptions\PayException;

interface PayInterface
{
    /**
     * 支付创建
     * @param string $outTradeNo 商户订单号
     * @param string $totalFee 支付金额
     * @param string $attach 回调内容
     * @param string $body 支付正文
     * @param array $options 其他参数
     * @return mixed
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = []);

    /**
     * 订单退款
     * @param string $outTradeNo 商户订单号
     * @param array $options 其他参数
     * @return array[refund_id] 外部平台退款流水号
     * @throws PayException
     */
    public function refund(string $outTradeNo, array $options = []);

    /**
     * 订单查询
     * @param string $outTradeNo 商户订单号
     * @param array $options 其他参数
     * @return mixed
     */
    public function query(string $outTradeNo, array $options = []);

    /**
     * 退款查询
     * @param string $outRefundNo 商户退款单号
     * @return array{refund_id:string, out_refund_no:string, status:string}
     */
    public function refundQuery(string $outRefundNo): array;

    /**
     * 订单关闭
     * @param string $outTradeNo 商户订单号
     * @param array $options
     * @return mixed
     */
    public function close(string $outTradeNo, array $options = []);

    /**
     * 回调
     * @return mixed
     */
    public function handleNotify();
}