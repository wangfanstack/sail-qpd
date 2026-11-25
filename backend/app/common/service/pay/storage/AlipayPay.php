<?php
/**
 * 支付宝支付驱动
 * 实现支付宝各种支付方式的统一接口
 */

namespace app\common\service\pay\storage;

use app\common\exceptions\PayException;
use app\common\interfaces\PayInterface;
use app\common\model\pay\PayRecord;
use app\common\service\alipay\AlipayService;
use app\common\service\pay\BasePay;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PayService;
use support\Container;
use support\Log;

/**
 * 支付宝支付驱动类
 * 
 * 支持支付方式：
 * - 101: 支付宝APP/网页支付
 * - 107: 支付宝扫码支付
 */
class AlipayPay extends BasePay implements PayInterface
{
    /**
     * 支付宝服务实例
     */
    private AlipayService $service;

    /**
     * 初始化支付宝支付
     * 
     * @param array $config 配置信息
     * @return void
     */
    public function initialization(array $config = []): void
    {
        // AlipayService 经 DI 注入时为无配置实例，必须用本次支付配置重新构造，
        // 否则 app_id / 私钥 / 支付宝公钥 等配置为空，导致签名失败
        $this->service = new AlipayService($config);
        Log::info('AlipayPay初始化', ['config_keys' => array_keys($config)]);
    }

    /**
     * 创建支付宝支付订单
     * 
     * @param string $outTradeNo 商户订单号
     * @param string $totalFee 支付金额
     * @param string $attach 附加数据（回调时返回）
     * @param string $body 订单描述
     * @param array $options 可选参数
     *        - product_code: 产品码（如 QUICK_MSECURITY_PAY）
     *        - return_url: 同步回调地址
     *        - notify_url: 异步回调地址
     *        - qr_code: 是否返回二维码（扫码支付用）
     * @return array 支付参数
     * @throws PayException
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = []): array
    {
        try {
            // 根据支付方式决定调用哪种支付接口
            $payment = $this->payPayment['coin_id'] ?? 0;
            
            // 构建业务扩展参数
            $bizContent = [
                'out_trade_no' => $outTradeNo,
                'total_amount' => is_numeric($totalFee) ? number_format((float)$totalFee, 2, '.', '') : $totalFee,
                'subject' => $body,
                'body' => $attach,
                'product_code' => $options['product_code'] ?? 'QUICK_MSECURITY_PAY',
            ];
            // passback_params 仅在业务附加参数非空时传入，空串会被支付宝判为非法参数（商家订单参数异常）
            if ($attach !== '') {
                $bizContent['passback_params'] = urlencode($attach);
            }
            // 过滤空字符串/空值字段，避免支付宝将空串判为非法参数（商家订单参数异常）
            $bizContent = array_filter($bizContent, function ($v) {
                return $v !== '' && $v !== null;
            });

            // 调用支付宝服务创建订单
            $result = $this->service->createOrder($bizContent, $options);

            Log::info('Alipay创建订单成功', [
                'outTradeNo' => $outTradeNo,
                'amount' => $totalFee,
                'payment' => $payment,
                'result' => $result
            ]);

            return [
                'order_sn' => $outTradeNo,
                'pay_amount' => $totalFee,
                'pay_data' => $result,
                'pay_type' => 'alipay',
                'identifier' => $outTradeNo, // 扫码支付需要识别码
            ];

        } catch (\Exception $exception) {
            Log::error('Alipay创建订单失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('支付宝支付创建失败：' . $exception->getMessage());
        }
    }

    /**
     * 订单退款
     * 
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     *        - refundOrderNo: 退款订单号
     *        - refundAmount: 退款金额
     *        - totalAmount: 订单总金额
     *        - remark: 退款备注
     *        - payRecordInfo: 支付记录信息（取 payment_info.transaction_id 作为支付宝交易号，与 out_trade_no 同时传）
     * @return array 退款结果
     * @throws PayException
     */
    public function refund(string $outTradeNo, array $options = []): array
    {
        try {
            $refundOrderNo = $options['refundOrderNo'] ?? '';
            if (empty($refundOrderNo)) {
                throw new PayException('支付宝退款：商户退款单号不能为空');
            }

            $refundAmt = $options['refundAmount'] ?? '';
            if (empty($refundAmt)) {
                throw new PayException('支付宝退款：退款金额不能为空');
            }

            $totalAmt = $options['orderAmount'] ?? $refundAmt;
            $remark = $options['remark'] ?? '订单退款';

            // 从支付记录中提取支付宝交易号（支付成功回调时已写入 payment_info.transaction_id），
            // 与 out_trade_no 同时传给退款接口（官方样例推荐两者同时传，可加速定位交易）
            $tradeNo = '';
            $payRecordInfo = $options['payRecordInfo'] ?? [];
            if (!empty($payRecordInfo['payment_info'])) {
                $paymentInfo = json_decode($payRecordInfo['payment_info'], true);
                if (is_array($paymentInfo)) {
                    $tradeNo = (string)($paymentInfo['transaction_id'] ?? '');
                }
            }

            $result = $this->service->refund(
                $outTradeNo,
                $refundOrderNo,
                $totalAmt,
                $refundAmt,
                $remark,
                $tradeNo
            );

            Log::info('Alipay退款成功', [
                'outTradeNo' => $outTradeNo,
                'refundOrderNo' => $refundOrderNo,
                'tradeNo' => $tradeNo,
                'result' => $result
            ]);

            // 支付宝同步退款响应不含退款流水号字段（响应中的 trade_no 是原支付交易号），
            // 退款单的唯一标识即 out_request_no（= 商户退款单号），故 refund_id 回填商户退款单号
            return [
                'refund_id' => $refundOrderNo,
                'out_refund_no' => $refundOrderNo,
            ];

        } catch (\Exception $exception) {
            Log::error('Alipay退款失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('支付宝退款失败：' . $exception->getMessage());
        }
    }

    /**
     * 退款查询
     *
     * 严重修复：原实现用 ltrim($outRefundNo, 'RF') 反推原订单号，但系统中 out_refund_no
     * 实际由 createOrderSn() 生成（20位数字，非 'RF'+订单号 规则），ltrim 还会误删前导 R/F 字符，
     * 导致传给支付宝的 out_trade_no 实为退款单号本身、查询必然失败。
     *
     * 现改为：从 pay_refund_record 反查真实原订单号（out_trade_no = paycode）后再查支付宝。
     *
     * 返回结构（与 PayInterface 契约及微信驱动保持一致）：
     * - refund_id:    支付宝退款流水号
     * - out_refund_no: 商户退款单号
     * - status:       退款状态（REFUND_SUCCESS 等 / 查询失败时为 QUERY_FAILED）
     * - amount:       退款金额（元）
     *
     * @param string $outRefundNo 商户退款单号
     * @return array{refund_id:string, out_refund_no:string, status:string, amount:mixed}
     * @throws PayException
     */
    public function refundQuery(string $outRefundNo): array
    {
        try {
            // 从退款记录反查真实原订单号（out_trade_no = paycode），而非字符串拼装
            $refundRecord = (new \app\common\model\pay\PayRefundRecord())
                ->where('out_refund_no', $outRefundNo)
                ->find();

            if (empty($refundRecord) || empty($refundRecord['out_trade_no'])) {
                Log::warning('Alipay退款查询：未找到退款记录或原订单号', ['outRefundNo' => $outRefundNo]);
                return [
                    'refund_id'      => '',
                    'out_refund_no'  => $outRefundNo,
                    'status'         => 'NO_RECORD',
                    'amount'         => '0',
                ];
            }

            $outTradeNo = $refundRecord['out_trade_no'];

            $result = $this->service->refundQuery($outTradeNo, $outRefundNo);

            Log::info('Alipay退款查询成功', [
                'outRefundNo' => $outRefundNo,
                'outTradeNo'  => $outTradeNo,
                'result'      => $result,
            ]);

            // 退款状态：支付宝返回 refund_status（可能为空，表示退款处理中）
            $status = $result['refund_status'] ?? '';

            return [
                // 退款流水号取响应中的 out_request_no（退款单号），与 refund() 中 refund_id 语义保持一致；
                // 响应中的 trade_no 是原支付交易号，仅记录在日志中作参考
                'refund_id'      => $result['out_request_no'] ?? $outRefundNo,
                'out_refund_no'  => $outRefundNo,
                'status'         => $status !== '' ? $status : 'PROCESSING',
                'amount'         => $result['refund_amount'] ?? '0',
            ];

        } catch (\Exception $exception) {
            Log::error('Alipay退款查询失败', [
                'outRefundNo' => $outRefundNo,
                'error'       => $exception->getMessage(),
            ]);
            return [
                'refund_id'      => '',
                'out_refund_no'  => $outRefundNo,
                'status'         => 'QUERY_FAILED',
                'amount'         => '0',
            ];
        }
    }

    /**
     * 订单查询
     * 
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     * @return array 订单信息
     * @throws PayException
     */
    public function query(string $outTradeNo, array $options = []): array
    {
        try {
            $result = $this->service->query($outTradeNo);

            Log::info('Alipay订单查询', [
                'outTradeNo' => $outTradeNo,
                'result' => $result
            ]);

            return [
                'trade_no' => $result['trade_no'] ?? '',  // 支付宝交易号
                'out_trade_no' => $result['out_trade_no'] ?? $outTradeNo,
                'total_amount' => $result['total_amount'] ?? '0',
                'trade_status' => $result['trade_status'] ?? '',
                'status' => $this->convertStatus($result['trade_status'] ?? ''),
            ];

        } catch (\Exception $exception) {
            Log::error('Alipay查询失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('支付宝订单查询失败：' . $exception->getMessage());
        }
    }

    /**
     * 关闭订单
     * 
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     * @return array 关闭结果
     * @throws PayException
     */
    public function close(string $outTradeNo, array $options = []): array
    {
        try {
            $result = $this->service->close($outTradeNo);

            Log::info('Alipay关闭订单', [
                'outTradeNo' => $outTradeNo,
                'result' => $result
            ]);

            return [
                'success' => true,
                'out_trade_no' => $outTradeNo,
            ];

        } catch (\Exception $exception) {
            Log::error('Alipay关闭订单失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('支付宝关闭订单失败：' . $exception->getMessage());
        }
    }

    /**
     * 处理支付宝回调通知
     * 
     * @return string 响应内容（success/fail）
     */
    public function handleNotify(): string
    {
        try {
            $result = $this->service->notify();
            
            Log::info('Alipay回调处理完成', ['result' => $result]);
            
            return $result;

        } catch (\Exception $exception) {
            Log::error('Alipay回调处理失败', [
                'error' => $exception->getMessage()
            ]);
            return 'fail';
        }
    }

    /**
     * 同步订单信息（主动查单 + 结果落地）
     *
     * 与 query() 的区别：query() 只查不落地，且支付宝业务失败（如订单不存在）会抛异常；
     * 本方法用于「异步通知未到达/超时」的兜底：先查询，再按交易状态幂等落地
     * （成功入账 / 关闭取消 / 待支付保持），供 PayQuerySyncService 定时调用。
     *
     * 返回结构在原查询结果基础上增加：
     * - settled: success 已入账 | closed 已关闭 | pending 待支付 | not_exist 交易不存在
     *            | amount_mismatch 金额不一致（拒绝入账，需人工核对） | skip 非待支付记录（幂等跳过）
     *            | failed 入账失败 | query_failed 查询系统异常
     *
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     * @return array 订单信息
     */
    public function sync(string $outTradeNo, array $options = []): array
    {
        try {
            $res = $this->service->querySafe($outTradeNo);
        } catch (\Exception $exception) {
            // 仅网络/网关级异常（签名、TLS、超时）会走到这里
            Log::error('Alipay同步订单失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            return [
                'trade_no' => '',
                'out_trade_no' => $outTradeNo,
                'total_amount' => '0',
                'trade_status' => '',
                'status' => 0,
                'sub_code' => '',
                'sub_msg' => $exception->getMessage(),
                'settled' => 'query_failed',
            ];
        }

        if (!$res['ok']) {
            // 业务失败：订单不存在（用户未在支付宝创建交易）属正常中间态，不计为异常
            $settled = $this->isTradeNotExist($res['sub_code']) ? 'not_exist' : 'query_failed';
            Log::info('Alipay同步订单：查询未成功', [
                'outTradeNo' => $outTradeNo,
                'sub_code' => $res['sub_code'],
                'sub_msg' => $res['sub_msg'],
            ]);
            return [
                'trade_no' => '',
                'out_trade_no' => $outTradeNo,
                'total_amount' => '0',
                'trade_status' => '',
                'status' => 0,
                'sub_code' => $res['sub_code'],
                'sub_msg' => $res['sub_msg'],
                'settled' => $settled,
            ];
        }

        $data = $res['data'];
        $tradeStatus = (string)($data['trade_status'] ?? '');
        $result = [
            'trade_no' => (string)($data['trade_no'] ?? ''),
            'out_trade_no' => (string)($data['out_trade_no'] ?? $outTradeNo),
            'total_amount' => (string)($data['total_amount'] ?? '0'),
            'trade_status' => $tradeStatus,
            'status' => $this->convertStatus($tradeStatus),
        ];
        $result['settled'] = $this->settle(
            $outTradeNo,
            $tradeStatus,
            $result['trade_no'],
            $result['total_amount']
        );

        Log::info('Alipay同步订单完成', [
            'outTradeNo' => $outTradeNo,
            'trade_status' => $tradeStatus,
            'settled' => $result['settled'],
        ]);

        return $result;
    }

    /**
     * 查单结果落地（成功入账 / 关闭取消 / 待支付保持）
     *
     * 幂等与并发约束：
     * - 本方法自身不加锁，调用方必须经 PayBusinessLock::business(from_id) 串行化
     *   （AlipayService::notify / PayQuerySyncService / PayBusiness::syncOrderInfo 均已加锁）；
     * - 锁内以「重新查库 + status 必须为待支付(TRADE_ING)」二次确认：重复调用/已被通知入账的记录直接跳过，
     *   因此「通知 + 查单」并发也不会重复进入业务链路；
     * - 业务落地复用 PayBusiness::success()/cancel()，与异步通知走完全一致的
     *   订单状态、业绩、奖金、公链积分链路，不新增旁路逻辑。
     *
     * @param string $outTradeNo 商户订单号
     * @param string $tradeStatus 支付宝交易状态
     * @param string $tradeNo 支付宝交易号（成功时回填 payment_info.transaction_id）
     * @param string $totalAmount 支付宝返回订单金额（元）
     * @return string 落地结果（见 sync() 注释）
     */
    protected function settle(string $outTradeNo, string $tradeStatus, string $tradeNo = '', string $totalAmount = '0'): string
    {
        /** @var PayService $payService */
        $payService = Container::get(PayService::class);
        $record = $payService->getPayRecordByOutTradeNo($outTradeNo);
        if (empty($record) || empty($record->id)) {
            Log::warning('Alipay查单落地：查无支付记录', ['out_trade_no' => $outTradeNo]);
            return 'skip';
        }

        // 锁内二次确认：读取数据库最新状态（实例内存状态可能已落后于并发流程）
        $status = (new PayRecord())->where('id', $record->id)->value('status');
        if ($status === null || (int)$status !== PayBusiness::TRADE_ING) {
            Log::info('Alipay查单落地：记录非待支付，跳过', [
                'out_trade_no' => $outTradeNo,
                'status' => $status,
            ]);
            return 'skip';
        }

        // 待支付：保持现状，由退避策略决定下次再查（最终由超时关闭任务兜底）
        if ($tradeStatus === 'WAIT_BUYER_PAY') {
            return 'pending';
        }

        // 交易关闭：用户未付款超时或商户主动关单。仅对「待支付」记录生效，故此处必然未支付成功，
        // 取消本地待支付记录与支付宝侧保持一致，避免用户拿着已失效的支付码反复尝试。
        if ($tradeStatus === 'TRADE_CLOSED') {
            $ok = $payService->getPayBusiness($record)->cancel();
            Log::info('Alipay查单落地：交易已关闭，本地记录置为取消', ['out_trade_no' => $outTradeNo, 'result' => $ok]);
            return $ok ? 'closed' : 'failed';
        }

        if ($tradeStatus !== 'TRADE_SUCCESS' && $tradeStatus !== 'TRADE_FINISHED') {
            return 'pending';
        }

        // 金额一致性校验：以「本次支付腿实付金额」pay_record.finish 为基准，
        // 与回调/汇付同一口径（组合支付、礼包分期时 order_info.pay_amount 是订单总额，不能用于单腿比对）
        if (!$this->queryAmountMatched($record, $totalAmount)) {
            $msg = sprintf(
                'Alipay查单落地：金额不一致拒绝入账 out_trade_no=%s query=%s local_finish=%s',
                $outTradeNo,
                $totalAmount,
                (string)$record['finish']
            );
            Log::error($msg);
            setErrLog($msg);
            return 'amount_mismatch';
        }

        $business = $payService->getPayBusiness($record);
        if ($tradeNo !== '') {
            $business->setTransactionId($tradeNo);
        }
        $ok = $business->success();
        if ($ok === false) {
            $msg = 'Alipay查单落地：入账失败 out_trade_no=' . $outTradeNo;
            Log::error($msg);
            setErrLog($msg);
        }
        return $ok === false ? 'failed' : 'success';
    }

    /**
     * 查单金额与本地实付金额一致性校验（误差 ≤ 0.01 元）
     */
    protected function queryAmountMatched($record, string $queryAmount): bool
    {
        $queryAmt = (float)$queryAmount;
        if ($queryAmt <= 0) {
            return false;
        }

        $localAmt = (float)($record['finish'] ?? 0);
        if ($localAmt <= 0) {
            // 兜底：记录无实付金额时回退订单金额（含礼包分期 stage_amount）
            $orderInfo = json_decode((string)($record['order_info'] ?? ''), true) ?: [];
            $localAmt = (float)($orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? 0);
        }

        return $localAmt > 0 && abs($localAmt - $queryAmt) <= 0.01;
    }

    /**
     * 支付宝业务错误码是否为「交易不存在」
     * （用户未在支付宝完成交易创建，属正常中间态，不应视为查询异常）
     */
    protected function isTradeNotExist(string $subCode): bool
    {
        return $subCode !== '' && stripos($subCode, 'TRADE_NOT_EXIST') !== false;
    }

    /**
     * 转换支付宝交易状态为系统状态
     * 
     * @param string $alipayStatus 支付宝状态
     * @return int 系统状态码
     */
    protected function convertStatus(string $alipayStatus): int
    {
        return match ($alipayStatus) {
            'TRADE_SUCCESS', 'TRADE_FINISHED' => 2, // 支付成功
            'WAIT_BUYER_PAY' => 0,                  // 等待支付
            'TRADE_CLOSED' => 3,                    // 交易关闭
            default => 0,
        };
    }
}
