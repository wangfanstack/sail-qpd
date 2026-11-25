<?php
/**
 * 汇聚支付驱动 (JainPay)
 *
 * 实现汇聚支付(Jainpay/Joinpay)与系统支付框架的对接
 * 支持：微信扫码、支付宝扫码、微信H5、支付宝H5等多种支付方式
 *
 * @author Nermif
 * @date 2025/02/11
 */

namespace app\common\service\pay\storage;

use app\common\exceptions\PayException;
use app\common\interfaces\PayInterface;
use app\common\service\jainpay\JainpayService;
use app\common\service\pay\BasePay;
use app\common\service\pay\PayBusiness;
use support\Container;
use support\Log;
use support\Redis;

/**
 * 汇聚支付驱动类
 *
 * 支持支付方式：
 * - 100: 微信支付（微信APP/网页支付）
 * - 101: 支付宝支付（支付宝APP/网页支付）
 * - 106: 微信扫码支付（扫码主扫）
 * - 107: 支付宝扫码支付（扫码主扫）
 * - 108: Joinpay微信扫码
 * - 109: Joinpay支付宝扫码
 * - 110: Joinpay微信H5
 * - 111: Joinpay支付宝H5
 *
 * 使用示例：
 * ```php
 * $pay = Container::get(JainPay::class);
 * $pay->initialization($config);
 * $result = $pay->create($outTradeNo, $totalFee, $attach, $body, $options);
 * ```
 */
class JainPay extends BasePay implements PayInterface
{
    /**
     * 汇聚支付服务实例
     *
     * 通过依赖注入自动获取，配置从config/pay.php读取
     */
    //#[Inject]
    private ?JainpayService $service = null;

    /**
     * 支付方式与交易类型映射
     *
     * 用于将系统支付方式编号转换为汇聚支付的交易类型代码
     */
    const PAYMENT_FRP_MAP = [
        100 => 'WEIXIN_APP3',       // 微信APP支付
        101 => 'ALIPAY_APP',        // 支付宝APP支付
        108 => 'WEIXIN_H5',         // Joinpay微信H5
        109 => 'ALIPAY_H5',         // Joinpay支付宝H5
        /*110 => 'WEIXIN_NATIVE',     // 微信扫码支付（主扫）
        111 => 'ALIPAY_NATIVE',     // 支付宝扫码支付（主扫）*/
    ];

    /**
     * 获取默认通知URL
     *
     * @return string 默认通知URL
     */
    private function getDefaultNotifyUrl(): string
    {
        return 'https://www.haoxkj.cn/api/pay/notify/jainPay';
    }

    /**
     * 初始化汇聚支付驱动
     *
     * 在服务容器注入后会自动调用，用于设置支付配置
     *
     * @param array $config 支付配置
     *        - merchant_no: 商户编号
     *        - key_md5: MD5签名密钥
     *        - sign_type: 签名类型 1=MD5, 2=RSA
     * @return void
     */
    public function initialization(array $config = []): void
    {
        // 保存配置
        if (!empty($config)) {
            $this->config = $config;
        }
        
        // 如果服务未注入或需要更新配置，重新创建服务实例
        if ($this->service === null || !empty($config)) {
            // 从配置文件获取默认配置
            $defaultConfig = config('pay.jainPay', []);
            
            Log::debug('JainPay配置加载', [
                'default_config' => $defaultConfig,
                'input_config' => $this->config,
            ]);

            // 合并传入的配置（传入的配置优先级更高）
            $finalConfig = array_merge($defaultConfig, $this->config);
            
            // 验证必要配置
            if (empty($finalConfig['merchant_no'])) {
                Log::error('JainPay配置错误：商户号为空', [
                    'final_config' => $finalConfig,
                ]);
                throw new PayException('汇聚支付配置错误：商户号(manual_no)未配置');
            }

            // 创建服务实例
            $this->service = new JainpayService($finalConfig);

            Log::info('JainPay驱动初始化成功', [
                'merchant_no' => $finalConfig['merchant_no'],
                'sign_type' => $finalConfig['sign_type'] ?? 1,
            ]);
        }
    }

    /**
     * 获取汇聚支付服务实例
     *
     * 确保服务已初始化后返回实例
     *
     * @return JainpayService
     * @throws PayException
     */
    protected function getService(): JainpayService
    {
        if ($this->service === null) {
            $this->initialization($this->config);
        }

        if ($this->service === null) {
            throw new PayException('汇聚支付服务未初始化');
        }

        return $this->service;
    }

    /**
     * 创建汇聚支付订单
     *
     * 根据支付方式自动选择对应的交易类型（WEIXIN_NATIVE/ALIPAY_NATIVE等）
     *
     * @param string $outTradeNo 商户订单号
     * @param string $totalFee 支付金额（元）
     * @param string $attach 附加数据（回调时原样返回）
     * @param string $body 订单描述/商品名称
     * @param array $options 可选参数
     *        - openid: 用户openid（微信JSAPI支付需要）
     *        - return_url: 同步回调地址
     *        - notify_url: 异步回调地址
     *        - mp: 公用回传参数
     *        - sub_merchant_no: 子商户号
     * @return array 支付结果
     *        - order_sn: 商户订单号
     *        - pay_data: 支付数据
     *        - pay_url: 支付跳转链接
     *        - pay_qr: 支付二维码（扫码支付）
     * @throws PayException
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = []): array
    {
        try {
            $service = $this->getService();

            // 获取当前支付方式
            $payment = $this->payPayment ?? 0;

            // 根据支付方式获取交易类型
            $frpCode = $this->getFrpCodeByPayment($payment);

            // 构建扩展参数
            $payOptions = [
                'product_desc' => $body,
                'mp' => $attach,
                'return_url' => $options['return_url'] ?? '',
                'notify_url' => $options['notify_url'] ?? $this->getDefaultNotifyUrl(),
                'frp_code' => $frpCode,
                'openid' => $options['openid'] ?? '',
                'sub_merchant_no' => $options['sub_merchant_no'] ?? '',
            ];
            setErrLog('构建参数');
            setErrLog(json_encode($payOptions));

            // 调用汇聚支付创建订单
            $result = $service->create($outTradeNo, $totalFee, $body, $payOptions);

            Log::info('JainPay创建订单成功', [
                'out_trade_no' => $outTradeNo,
                'amount' => $totalFee,
                'payment' => $payment,
                'frp_code' => $frpCode,
            ]);

            return [
                'order_sn' => $outTradeNo,
                'pay_amount' => $totalFee,
                'pay_data' => $result['pay_data'] ?? [],
                'pay_url' => $result['pay_url'] ?? '',
                'pay_qr' => $result['pay_qr'] ?? '',
                'trade_no' => $result['trade_no'] ?? '',
                // 通道标识：前端按 data.pay_type 分发（纯新增字段）
                'pay_type' => 'jainpay',
            ];

        } catch (\Exception $exception) {
            Log::error('JainPay创建订单失败', [
                'out_trade_no' => $outTradeNo,
                'error' => $exception->getMessage(),
            ]);
            throw new PayException('汇聚支付创建失败：' . $exception->getMessage());
        }
    }

    /**
     * 订单退款
     *
     * 支持部分退款和全额退款
     *
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     *        - refundOrderNo: 商户退款单号（必填）
     *        - refundAmount: 退款金额（必填）
     *        - orderAmount: 原订单总金额
     *        - remark: 退款备注
     * @return array 退款结果
     *        - refund_id: 汇聚退款交易号
     *        - out_refund_no: 商户退款单号
     * @throws PayException
     */
    public function refund(string $outTradeNo, array $options = []): array
    {
        try {
            $service = $this->getService();

            // 验证必填参数
            $refundOrderNo = $options['refundOrderNo'] ?? '';
            if (empty($refundOrderNo)) {
                throw new PayException('汇聚退款：商户退款单号不能为空');
            }

            $refundAmt = $options['refundAmount'] ?? '';
            if (empty($refundAmt)) {
                throw new PayException('汇聚退款：退款金额不能为空');
            }

            // 调用汇聚退款接口
            $result = $service->refund(
                $outTradeNo,
                $refundOrderNo,
                $refundAmt,
                [
                    'reason' => $options['remark'] ?? '订单退款',
                    'notify_url' => $options['notify_url'] ?? '',
                ]
            );

            Log::info('JainPay退款成功', [
                'out_trade_no' => $outTradeNo,
                'refund_order_no' => $refundOrderNo,
            ]);

            return [
                'refund_id' => $result['refund_id'] ?? '',
                'out_refund_no' => $refundOrderNo,
            ];

        } catch (\Exception $exception) {
            Log::error('JainPay退款失败', [
                'out_trade_no' => $outTradeNo,
                'error' => $exception->getMessage(),
            ]);
            throw new PayException('汇聚退款失败：' . $exception->getMessage());
        }
    }

    /**
     * 订单查询
     *
     * 查询订单的支付状态和详细信息
     *
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数（预留）
     * @return array 订单信息
     *        - trade_no: 汇聚交易号
     *        - out_trade_no: 商户订单号
     *        - amount: 订单金额
     *        - status: 交易状态
     *        - pay_time: 支付时间
     * @throws PayException
     */
    public function query(string $outTradeNo, array $options = []): array
    {
        try {
            $service = $this->getService();

            $result = $service->query($outTradeNo);

            Log::info('JainPay订单查询', [
                'out_trade_no' => $outTradeNo,
                'status' => $result['status'] ?? '',
            ]);

            return [
                'trade_no' => $result['trade_no'] ?? '',
                'out_trade_no' => $result['out_trade_no'] ?? $outTradeNo,
                'total_amount' => $result['amount'] ?? '0',
                'trade_status' => $result['status'] ?? '',
                'pay_time' => $result['pay_time'] ?? '',
                'status' => $this->convertStatus($result['status'] ?? ''),
            ];

        } catch (\Exception $exception) {
            Log::error('JainPay查询失败', [
                'out_trade_no' => $outTradeNo,
                'error' => $exception->getMessage(),
            ]);
            throw new PayException('汇聚订单查询失败：' . $exception->getMessage());
        }
    }

    /**
     * 退款查询
     *
     * 汇聚底层服务暂未提供退款查询接口，统一返回「不支持远程查询」，
     * 避免调用不存在的方法导致 Fatal Error；上层应降级为 DB 退款记录状态对账。
     *
     * @param string $outRefundNo 商户退款单号
     * @param array $options 可选参数
     * @return array 退款状态信息，含标准化字段 status（1=退款成功 2=退款失败 0=处理中）
     */
    public function refundQuery(string $outRefundNo, array $options = []): array
    {
        Log::info('JainPay退款查询：渠道暂不支持远程退款查询，降级为本地状态', [
            'outRefundNo' => $outRefundNo,
        ]);

        return [
            'refund_id'      => '',
            'out_refund_no'  => $outRefundNo,
            'refund_status'  => 0,
            'status'         => 0,
            'refund_amount'  => '0',
            'success_time'   => '',
            'unsupported'    => true,
        ];
    }

    /**
     * 关闭订单
     *
     * 注意：汇聚支付不直接支持关闭订单，此方法通过查询订单状态判断
     *
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数（预留）
     * @return array 关闭结果
     * @throws PayException
     */
    public function close(string $outTradeNo, array $options = []): array
    {
        try {
            $service = $this->getService();

            $result = $service->close($outTradeNo);

            Log::info('JainPay关闭订单', [
                'out_trade_no' => $outTradeNo,
                'result' => $result,
            ]);

            return [
                'success' => $result['success'] ?? false,
                'msg' => $result['msg'] ?? '',
                'out_trade_no' => $outTradeNo,
            ];

        } catch (\Exception $exception) {
            Log::error('JainPay关闭订单失败', [
                'out_trade_no' => $outTradeNo,
                'error' => $exception->getMessage(),
            ]);
            throw new PayException('汇聚关闭订单失败：' . $exception->getMessage());
        }
    }

    /**
     * 处理支付回调通知
     *
     * 验证回调签名并处理订单状态
     *
     * @param array $params 回调参数
     * @return string 响应内容（success/fail）
     */
    public function handleNotify(array $params = []): string
    {
        $orderNo = '';
        $lockKey = '';
        $lockToken = '';
        $lockAcquired = false;
        try {
            $service = $this->getService();

            // 获取并验证回调数据
            $notifyData = $service->notify($params);

            // 获取订单状态
            $orderNo = $notifyData['order_no'] ?? '';
            $status = $notifyData['status'] ?? '';

            Log::info('JainPay回调处理', [
                'order_no' => $orderNo,
                'status' => $status,
            ]);

            if (empty($orderNo)) {
                Log::warning('JainPay回调订单号为空', ['params' => $params]);
                return 'fail';
            }

            // 幂等保护：同一订单并发回调加分布式锁，防止重复入账造成资金风险
            $lockKey = 'jainpay:notify:lock:' . $orderNo;
            $lockToken = uniqid('', true);
            if (Redis::setNx($lockKey, $lockToken)) {
                Redis::expire($lockKey, 300);
                $lockAcquired = true;
            } else {
                // 未能获取锁说明正在/刚处理过，返回 fail 触发网关重试（业务 success 幂等，不会重复入账）
                Log::info('JainPay回调并发锁冲突，返回 fail 触发网关重试', ['order_no' => $orderNo]);
                return 'fail';
            }

            // 根据状态处理订单
            if ($status === '100') {
                // 支付成功，调用业务处理
                $this->handlePaySuccess($orderNo, $notifyData);
            } elseif ($status === '101') {
                // 支付失败
                $this->handlePayFailed($orderNo, $notifyData);
            }

            // 返回成功响应
            return $service->response(true);

        } catch (\Exception $exception) {
            Log::error('JainPay回调处理失败', [
                'order_no' => $orderNo,
                'error' => $exception->getMessage(),
            ]);
            return 'fail';
        } finally {
            // 仅释放本请求持有的锁（校验 token 防止误删并发请求续期的锁）
            if ($lockAcquired && $lockKey !== '' && Redis::get($lockKey) === $lockToken) {
                Redis::del($lockKey);
            }
        }
    }

    /**
     * 同步订单信息
     *
     * 主动查询订单状态并更新
     *
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数（预留）
     * @return array 订单信息
     */
    public function sync(string $outTradeNo, array $options = []): array
    {
        try {
            $service = $this->getService();

            // 同步订单信息
            $result = $service->syncOrderInfo($outTradeNo);

            return is_array($result) ? $result : [];

        } catch (\Exception $exception) {
            Log::error('JainPay同步订单失败', [
                'out_trade_no' => $outTradeNo,
                'error' => $exception->getMessage(),
            ]);
            return ['success' => false, 'error' => $exception->getMessage()];
        }
    }

    /**
     * 根据支付方式获取交易类型
     *
     * @param int $payment 支付方式编号（100/101/106/107/108/109/110/111）
     * @return string 交易类型代码（WEIXIN_NATIVE/ALIPAY_NATIVE等）
     */
    protected function getFrpCodeByPayment(int $payment): string
    {
        // 如果外部传入了自定义交易类型，优先使用
        if (is_array($this->payPayment) && isset($this->payPayment['frp_code'])) {
            return $this->payPayment['frp_code'];
        }

        // 根据支付方式映射表获取
        return self::PAYMENT_FRP_MAP[$payment] ?? 'WEIXIN_H5';
    }

    /**
     * 转换汇聚支付状态为系统状态
     *
     * @param string $status 汇聚支付状态码
     * @return int 系统状态码
     *         0=待支付/处理中, 1=支付成功, 2=支付失败, 3=已关闭
     */
    protected function convertStatus(string $status): int
    {
        return match ($status) {
            '100' => 1,  // 支付成功
            '101' => 2,  // 支付失败
            '102' => 3,  // 订单关闭
            '0', '99' => 0,  // 待支付/处理中
            default => 0,
        };
    }

    /**
     * 处理支付成功
     *
     * @param string $orderNo 订单号
     * @param array $data 回调数据
     * @return void
     */
    protected function handlePaySuccess(string $orderNo, array $data): void
    {
        Log::info('JainPay支付成功处理', [
            'order_no' => $orderNo,
            'trade_no' => $data['trade_no'] ?? '',
            'amount' => $data['amount'] ?? '',
        ]);

        // 调用PayBusiness处理支付成功
        try {
            /** @var \app\common\service\pay\PayService $payService */
            $payService = Container::get(\app\common\service\pay\PayService::class);
            $record = $payService->getPayRecordByOutTradeNo($orderNo);
            if (!empty($record)) {
                $business = $payService->getPayBusiness($record);
                if (!$business->isSuccess()) {
                    // 设置交易流水号
                    if (!empty($data['trade_no'])) {
                        $business->setTransactionId($data['trade_no']);
                    }
                    // 处理支付成功
                    $business->success();
                }
            }
        } catch (\Exception $exception) {
            Log::error('JainPay支付成功处理失败', [
                'order_no' => $orderNo,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * 处理支付失败
     *
     * @param string $orderNo 订单号
     * @param array $data 回调数据
     * @return void
     */
    protected function handlePayFailed(string $orderNo, array $data): void
    {
        Log::info('JainPay支付失败处理', [
            'order_no' => $orderNo,
            'trade_no' => $data['trade_no'] ?? '',
        ]);

        try {
            /** @var \app\common\service\pay\PayService $payService */
            $payService = Container::get(\app\common\service\pay\PayService::class);
            $record = $payService->getPayRecordByOutTradeNo($orderNo);
            if (empty($record)) {
                Log::warning('JainPay支付失败：未找到支付记录', ['order_no' => $orderNo]);
                return;
            }

            // 仅处理待支付状态记录，避免对已支付/已取消订单重复处理
            if ((int)$record['status'] !== PayBusiness::TRADE_ING) {
                Log::info('JainPay支付失败：订单非待支付状态，跳过', [
                    'order_no' => $orderNo,
                    'status' => $record['status'],
                ]);
                return;
            }

            // 标记支付记录为取消，避免第三方预授权/待支付状态长期悬挂
            $business = $payService->getPayBusiness($record);
            $business->cancel();

            Log::info('JainPay支付失败：订单已标记为取消', ['order_no' => $orderNo]);
        } catch (\Exception $exception) {
            Log::error('JainPay支付失败处理异常', [
                'order_no' => $orderNo,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
