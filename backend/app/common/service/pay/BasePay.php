<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/11
 * Time: 14:53
 */

namespace app\common\service\pay;

abstract class BasePay
{
    protected $payPayment;

    protected $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->initialization($config);
    }

    public abstract function initialization(array $config = []);

    /**
     * 设置支付方式
     * @param  $payPayment
     * @return $this
     */
    public function setPayPayment($payPayment): BasePay
    {
        $this->payPayment = $payPayment;
        return $this;
    }

    public function makeOutTradeNo()
    {
        return createOrderSn();
    }

}