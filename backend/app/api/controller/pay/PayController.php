<?php

namespace app\api\controller\pay;

use app\api\controller\BaseController;
use app\api\service\pay\PayNotifyService;
use app\api\service\pay\PayService;
use app\common\exceptions\AppException;
use DI\Attribute\Inject;
use support\Container;
use support\exception\BusinessException;
use support\Log;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class PayController extends BaseController
{
    #[Inject]
    protected PayService $service;

    /**
     * 支付方式
     * @return void
     * @throws AppException
     * @throws BusinessException
     */
    public function payment()
    {
        $data = $this->request->getMore([
            'order_sn',
            'payment_type',
            ['params', []],
            ['payment', []],
        ]);
        $this->validate($data, 'pay.payment');
        setErrLog('pay.payment');
        setErrLog(json_encode($data));
        // 补齐调用方 uid 与单号：此前只记录入参整体与结果，
        // 无法判断「订单不存在」是单号错误还是 uid 与订单归属不一致。
        setErrLog(sprintf('pay.payment uid=%s orderSn=%s', $this->userId, $data['order_sn'] ?? ''));
        $result = $this->service->getPayment($this->user, $data, $this->request->platform);
        setErrLog(json_encode($result->getData()));
        $this->result($result);
    }

    /**
     * 支付提交
     * @return void
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function submit()
    {
        $data = $this->request->postMore([
            'order_sn',
            'payment_type',
            ['params', []], // /其他附带参数 json字符串
            'payment',
            ['safe_pwd', null],
            'frontUrl',
            'channel',
        ]);
        setErrLog('支付提交');
        setErrLog(json_encode($data));
        if ($data['params']) {
            $data['params'] = json_decode(html_entity_decode($data['params']), true);
        }
        array_walk($data['payment'], function (&$value) {
            if (is_string($value)) {
                $value = json_decode($value, true);
            }
        });
        $data['uid'] = $this->userId;

        $this->validate($data, 'pay.submit');
        try {
            $result = $this->service->pay($this->user, $data, $this->request->platform);
            setErrLog('支付提交结果');
            setErrLog(json_encode($result->getData()));
        } catch (AppException $e) {
            // 业务异常（如 verifySafePassword 抛出的「交易密码不能为空」）转为格式化友好响应，
            // 避免 500 内部错误与堆栈直出前端。
            setErrLog('支付提交业务异常拦截：' . $e->getMessage());
            $this->result(res()->fail($e->getMessage() ?: '支付失败'));
            return;
        }

        // 成功响应回传本次请求的支付模块（payment_type）：
        //  - 外部支付（微信/支付宝/扫码/汇款）的拉起参数在 data 内，直接合并进 data，前端按原有方式读取；
        //  - 内部支付（余额/积分等）data 为 null，此时不包一层（保持 data=null 语义，避免客户端误判"需要拉起支付"），
        //    统一通过顶层属性 payment_type 返回，两种读取方式都能取到。
        if ($result->isSuccess()) {
            $paymentType = (string)$data['payment_type'];
            if (is_array($result->getData())) {
                $resultData = $result->getData();
                $resultData['payment_type'] = $paymentType;
                $result->setData($resultData);
            }
            $result->attr('payment_type', $paymentType);
        }
        $this->result($result);
    }

    /**
     * 汇款支付（上传汇款凭据）
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function voucher()
    {
        $data = $this->request->postMore([
            'order_sn',
            'payment_type',
            ['params', []], // /其他附带参数 json字符串
            'identifier',
            'voucher',
        ]);
        $this->validate($data, 'pay.voucher');
        $result = $this->service->uploadPaymentVoucher($this->user, $data);
        $this->result($result);
    }

    public function jainPayNotify()
    {
        // 汇聚支付回调为GET请求，参数在URL查询字符串中
        $params = $this->request->get();
        
        if (empty($params)) {
            setErrLog('汇聚支付回调参数为空');
            return response('fail');
        }
        
        // 记录回调参数日志
        Log::info('JainPay回调通知', [
            'params' => $params,
            'merchant_no' => $params['r1_MerchantNo'] ?? '',
            'order_no' => $params['r2_OrderNo'] ?? '',
            'amount' => $params['r3_Amount'] ?? '',
            'status' => $params['r6_Status'] ?? '',
        ]);
        
        /** @var PayNotifyService $service */
        $service = Container::get(PayNotifyService::class);
        return $service->jainNotify($params);
    }

    /**
     * 微信支付回调通知
     * @return mixed|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function wechatNotify()
    {
        setErrLog($this->request->getContent());
        if (empty($this->request->getContent())) {
            return response('fail', 200, ['Content-Type' => 'text/xml']);
        }
        /** @var PayNotifyService $service */
        $service = Container::get(PayNotifyService::class);
        // 微信要求以 text/xml 返回 SUCCESS/FAIL 报文
        return response($service->wechatNotify(), 200, ['Content-Type' => 'text/xml']);
    }

    /**
     * 微信支付 V3 回调通知（JSON响应，与V2的XML响应不同）
     * 
     * V3 回调特点：
     * - 验证 HTTP 头 Wechatpay-Signature、Wechatpay-Timestamp、Wechatpay-Nonce
     * - AES-GCM 解密 resource.ciphertext
     * - 返回 JSON 格式的 SUCCESS/FAIL
     * 
     * @return mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function wechatV3Notify()
    {
        $rawBody = $this->request->rawBody();
        Log::info('V3微信支付回调通知', [
            'signature'  => $this->request->header('Wechatpay-Signature', ''),
            'timestamp'  => $this->request->header('Wechatpay-Timestamp', ''),
            'nonce'      => $this->request->header('Wechatpay-Nonce', ''),
            'serial'     => $this->request->header('Wechatpay-Serial', ''),
        ]);

        if (empty($rawBody)) {
            Log::warning('V3微信支付回调body为空');
            return response(json_encode([
                'code'    => 'FAIL',
                'message' => 'body为空',
            ], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        // 防重放：校验 Wechatpay-Timestamp 与服务器时间偏差不超过 ±300 秒
        $timestamp = (int)$this->request->header('Wechatpay-Timestamp', 0);
        if ($timestamp <= 0 || abs(time() - $timestamp) > 300) {
            Log::warning('V3微信支付回调时间戳异常（疑似重放或时钟漂移）', [
                'timestamp' => $timestamp,
                'server'    => time(),
            ]);
            return response(json_encode([
                'code'    => 'FAIL',
                'message' => 'timestamp expired',
            ], JSON_UNESCAPED_UNICODE), 403, ['Content-Type' => 'application/json']);
        }

        try {
            $service = new \app\common\service\weChat\WechatPayServiceV3();
            $result = $service->notify();
            return response($result, 200, ['Content-Type' => 'application/json']);
        } catch (\app\common\exceptions\PayException $e) {
            // 业务处理失败：记录详细错误，但仅向微信回显通用文案，避免敏感信息外泄
            Log::error('V3微信支付回调处理失败', ['error' => $e->getMessage()]);
            return response(json_encode([
                'code'    => 'FAIL',
                'message' => 'callback handle failed',
            ], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        } catch (\Throwable $e) {
            Log::error('V3微信支付回调未知异常', ['error' => $e->getMessage()]);
            return response(json_encode([
                'code'    => 'FAIL',
                'message' => 'internal error',
            ], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }
    }

    /**
     * 支付宝异步回调通知（无需用户认证，靠支付宝签名验签）
     * @return mixed
     */
    public function alipayNotify()
    {
        /** @var PayNotifyService $service */
        $service = Container::get(PayNotifyService::class);
        // AlipayService::notify() 内部用 request()->post() 取参数并验签，
        // 验签通过且支付成功后返回 'success'，否则 'fail'
        return $service->alipayNotify();
    }
    
    /**
     * 汇付（斗拱）支付回调通知（无需用户认证，靠汇付公钥验签）
     *
     * 汇付以 application/x-www-form-urlencoded POST 回调，信封字段
     * resp_code / resp_desc / resp_data(JSON 字符串) / sign；
     * 应答内容为纯字符串 RECV_ORD_ID_{req_seq_id}。
     *
     * @return mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function huifuNotify()
    {
        /** @var PayNotifyService $service */
        $service = Container::get(PayNotifyService::class);
        return $this->handleHuifuNotify([$service, 'huifuNotify'], '汇付回调通知');
    }

    /**
     * 汇付收银台（托管支付）回调通知（无需用户认证，靠汇付公钥验签）
     *
     * 报文结构、验签与应答格式与聚合支付完全一致，仅通道驱动不同。
     *
     * @return mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function huifuCashierNotify()
    {
        /** @var PayNotifyService $service */
        $service = Container::get(PayNotifyService::class);
        return $this->handleHuifuNotify([$service, 'huifuCashierNotify'], '汇付收银台回调通知');
    }

    /**
     * 汇付出款（余额支付 / 主动取现）回调通知（无需用户认证，靠汇付公钥验签）
     *
     * 与收款回调的区别：按 finance_withdraw 的单据反查，而不是 pay_record；
     * 应答同样是 RECV_ORD_ID_{req_seq_id}。
     *
     * @return mixed
     */
    public function huifuPayoutNotify()
    {
        return $this->handleHuifuNotify(function (array $params) {
            return (new \app\common\service\finance\HuifuPayoutNotifyService())->handle($params);
        }, '汇付出款回调通知');
    }

    /**
     * 汇付系回调统一处理（聚合支付 / 收银台 共用）
     *
     * @param callable $dispatch 分发方法（接收 $params，返回应答字符串）
     * @param string $logTag 日志标识
     * @return mixed
     */
    private function handleHuifuNotify(callable $dispatch, string $logTag)
    {
        $params = $this->request->post();

        // 兜底：少数部署场景以 JSON 报文回调
        if (empty($params)) {
            $raw = $this->request->rawBody();
            if (!empty($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $params = $decoded;
                }
            }
        }

        Log::info($logTag, [
            'resp_code' => $params['resp_code'] ?? '',
            'has_sign'  => !empty($params['sign']),
        ]);

        $content = (string)$dispatch($params);

        // 确认应答：200 + RECV_ORD_ID_{req_seq_id}；
        // 入账异常未确认时返回 500，触发汇付按机制重试，避免漏单
        if (strpos($content, 'RECV_ORD_ID_') !== 0) {
            return response('FAIL', 500, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return response($content, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * 订单支付状态查询
     * @return void
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function status()
    {
        $data = $this->request->getMore([
            'paycode',
            'payment_type',
        ]);
        
        //$this->validate($data, 'pay.status');
        
        $result = $this->service->getPayRecordStatus($this->user['id'], $data['paycode']);
        $this->result($result);
    }
}