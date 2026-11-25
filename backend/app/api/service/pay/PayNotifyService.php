<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/5
 * Time: 18:02
 */

namespace app\api\service\pay;

use DI\Attribute\Inject;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class PayNotifyService
{

    #[Inject]
    protected \app\common\service\pay\PayService $service;

    /**
     * 微信回调
     * @return mixed|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function wechatNotify()
    {
        $pay = $this->service->getPayInstance('wechatPay');
        $response = $pay->handleNotify();
        return $response;
    }

    /**
     * 汇聚支付回调
     * @param array $params 回调参数
     * @return mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function jainNotify($params = [])
    {
        $pay = $this->service->getPayInstance('jainPay');
        $response = $pay->handleNotify($params);
        return $response;
    }

    /**
     * 支付宝回调
     * @return mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function alipayNotify()
    {
        $pay = $this->service->getPayInstance('alipayPay');
        return $pay->handleNotify();
    }

    /**
     * 汇付（斗拱）支付回调
     *
     * 汇付以 application/x-www-form-urlencoded POST 回调，信封含 resp_data(JSON 字符串) + sign，
     * 验签通过且交易成功后入账；应答内容为 RECV_ORD_ID_{req_seq_id}。
     *
     * @param array $params 回调参数
     * @return string
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function huifuNotify($params = [])
    {
        $pay = $this->service->getPayInstance('huifu');
        return (string)$pay->handleNotify($params);
    }

    /**
     * 汇付收银台（托管支付）回调
     *
     * 报文结构、验签与应答格式与聚合支付一致，仅通道驱动不同（huifuCashier）。
     *
     * @param array $params 回调参数
     * @return string
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function huifuCashierNotify($params = [])
    {
        $pay = $this->service->getPayInstance('huifuCashier');
        return (string)$pay->handleNotify($params);
    }
}