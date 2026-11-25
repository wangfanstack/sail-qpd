<?php
/**
 * 杉德支付驱动
 * 实现杉德支付各种支付方式的统一接口
 */

namespace app\common\service\pay\storage;

use app\common\exceptions\PayException;
use app\common\interfaces\PayInterface;
use app\common\service\pay\BasePay;
use DI\Attribute\Inject;
use support\Log;

/**
 * 杉德支付驱动类
 * 
 * 支持支付方式：
 * - 100: 微信支付（通过杉德通道）
 * - 101: 支付宝支付（通过杉德通道）
 * - 106: 微信扫码（杉德）
 * - 107: 支付宝扫码（杉德）
 */
class SandPay extends BasePay implements PayInterface
{
    /**
     * 杉德服务实例
     */
    #[Inject]
    private ?\app\common\service\sandpay\SandpayService $service = null;

    /**
     * 初始化杉德支付
     * 
     * @param array $config 配置信息
     * @return void
     */
    public function initialization(array $config = []): void
    {
        Log::info('SandPay初始化', ['config_keys' => array_keys($config)]);
    }

    /**
     * 创建杉德支付订单
     * 
     * @param string $outTradeNo 商户订单号
     * @param string $totalFee 支付金额
     * @param string $attach 附加数据
     * @param string $body 订单描述
     * @param array $options 可选参数
     *        - pay_type: 支付类型（wechat/alipay）
     *        - trade_type: 交易类型（NATIVE/JSAPI/APP等）
     *        - openid: 用户openid（JSAPI支付需要）
     *        - return_url: 同步回调地址
     *        - notify_url: 异步回调地址
     * @return array 支付参数
     * @throws PayException
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = []): array
    {
        try {
            // 判断支付方式
            $payment = $this->payPayment['coin_id'] ?? 0;
            
            // 根据支付方式确定支付类型
            $payType = $this->getPayTypeByPayment($payment);
            $tradeType = $options['trade_type'] ?? $this->getTradeTypeByPayment($payment);

            // 构建订单参数
            $orderData = [
                'order_no' => $outTradeNo,
                'amount' => $totalFee,
                'body' => $body,
                'attach' => $attach,
                'pay_type' => $payType,
                'trade_type' => $tradeType,
                'openid' => $options['openid'] ?? '',
                'return_url' => $options['return_url'] ?? '',
                'notify_url' => $options['notify_url'] ?? '',
            ];

            // 调用杉德服务创建订单
            $result = $this->service->create($orderData);

            Log::info('SandPay创建订单成功', [
                'outTradeNo' => $outTradeNo,
                'amount' => $totalFee,
                'payment' => $payment,
                'pay_type' => $payType,
                'trade_type' => $tradeType,
            ]);

            return [
                'order_sn' => $outTradeNo,
                'pay_amount' => $totalFee,
                'pay_data' => $result['pay_data'] ?? [],
                'pay_url' => $result['pay_url'] ?? '',      // 跳转支付链接
                'pay_qr' => $result['pay_qr'] ?? '',        // 扫码支付二维码
                'pay_type' => 'sandpay',
                'identifier' => $outTradeNo,
            ];

        } catch (\Exception $exception) {
            Log::error('SandPay创建订单失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('杉德支付创建失败：' . $exception->getMessage());
        }
    }

    /**
     * 订单退款
     * 
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     * @return array 退款结果
     * @throws PayException
     */
    public function refund(string $outTradeNo, array $options = []): array
    {
        try {
            $refundOrderNo = $options['refundOrderNo'] ?? '';
            if (empty($refundOrderNo)) {
                throw new PayException('杉德退款：商户退款单号不能为空');
            }

            $refundAmt = $options['refundAmount'] ?? '';
            if (empty($refundAmt)) {
                throw new PayException('杉德退款：退款金额不能为空');
            }

            $result = $this->service->refund(
                $outTradeNo,
                $refundOrderNo,
                $refundAmt,
                $options['remark'] ?? '订单退款'
            );

            Log::info('SandPay退款成功', [
                'outTradeNo' => $outTradeNo,
                'refundOrderNo' => $refundOrderNo,
            ]);

            return [
                'refund_id' => $result['refund_id'] ?? '',
                'out_refund_no' => $refundOrderNo,
            ];

        } catch (\Exception $exception) {
            Log::error('SandPay退款失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('杉德退款失败：' . $exception->getMessage());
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

            Log::info('SandPay订单查询', [
                'outTradeNo' => $outTradeNo,
                'result' => $result
            ]);

            return [
                'trade_no' => $result['trade_no'] ?? '',
                'out_trade_no' => $result['out_trade_no'] ?? $outTradeNo,
                'total_amount' => $result['total_amount'] ?? '0',
                'trade_status' => $result['status'] ?? '',
                'status' => $this->convertStatus($result['status'] ?? ''),
            ];

        } catch (\Exception $exception) {
            Log::error('SandPay查询失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('杉德订单查询失败：' . $exception->getMessage());
        }
    }

    /**
     * 退款查询
     *
     * 根据退款单号查询杉德渠道退款状态。
     *
     * @param string $outRefundNo 商户退款单号
     * @param array $options 可选参数
     * @return array 退款状态信息，含标准化字段 status（1=退款成功 2=退款失败 0=处理中）
     * @throws PayException
     */
    public function refundQuery(string $outRefundNo, array $options = []): array
    {
        // 杉德底层服务暂未提供退款查询接口，统一返回「不支持远程查询」，
        // 避免调用不存在的方法导致 Fatal Error；上层应降级为 DB 退款记录状态对账。
        Log::info('SandPay退款查询：渠道暂不支持远程退款查询，降级为本地状态', [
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
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     * @return array 关闭结果
     * @throws PayException
     */
    public function close(string $outTradeNo, array $options = []): array
    {
        try {
            $result = $this->service->close($outTradeNo);

            Log::info('SandPay关闭订单', [
                'outTradeNo' => $outTradeNo,
                'result' => $result
            ]);

            return [
                'success' => true,
                'out_trade_no' => $outTradeNo,
            ];

        } catch (\Exception $exception) {
            Log::error('SandPay关闭订单失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            throw new PayException('杉德关闭订单失败：' . $exception->getMessage());
        }
    }

    /**
     * 处理杉德回调通知
     * 
     * @return string 响应内容
     */
    public function handleNotify(): string
    {
        try {
            $result = $this->service->notify();
            
            Log::info('SandPay回调处理完成', ['result' => $result]);
            
            return $result;

        } catch (\Exception $exception) {
            Log::error('SandPay回调处理失败', [
                'error' => $exception->getMessage()
            ]);
            return 'fail';
        }
    }

    /**
     * 同步订单信息
     * 
     * @param string $outTradeNo 商户订单号
     * @param array $options 可选参数
     * @return array 订单信息
     */
    public function sync(string $outTradeNo, array $options = []): array
    {
        try {
            $this->service->syncOrderInfo($outTradeNo);
            return $this->query($outTradeNo);
        } catch (\Exception $exception) {
            Log::error('SandPay同步订单失败', [
                'outTradeNo' => $outTradeNo,
                'error' => $exception->getMessage()
            ]);
            return ['success' => false, 'error' => $exception->getMessage()];
        }
    }

    /**
     * 根据支付方式获取支付类型
     * 
     * @param int $payment 支付方式编号
     * @return string 支付类型（wechat/alipay）
     */
    protected function getPayTypeByPayment(int $payment): string
    {
        return match ($payment) {
            100, 106, 108, 110 => 'wechat',  // 微信支付类
            101, 107, 109, 111 => 'alipay',  // 支付宝支付类
            default => 'wechat',
        };
    }

    /**
     * 根据支付方式获取交易类型
     * 
     * @param int $payment 支付方式编号
     * @return string 交易类型（NATIVE/JSAPI/APP等）
     */
    protected function getTradeTypeByPayment(int $payment): string
    {
        return match ($payment) {
            100 => 'APP',           // 微信APP
            106, 108 => 'NATIVE',   // 微信扫码
            110 => 'MWEB',          // 微信H5
            101 => 'APP',           // 支付宝APP
            107, 109 => 'NATIVE',   // 支付宝扫码
            111 => 'MWEB',          // 支付宝H5
            default => 'NATIVE',
        };
    }

    /**
     * 转换杉德交易状态为系统状态
     * 
     * @param string $status 杉德状态
     * @return int 系统状态码
     */
    protected function convertStatus(string $status): int
    {
        return match ($status) {
            'SUCCESS', 'FINISHED' => 2,  // 支付成功
            'PENDING', 'PROCESSING' => 0, // 处理中
            'CLOSED', 'CANCELLED' => 3,   // 已关闭
            default => 0,
        };
    }
}
