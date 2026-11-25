<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/20
 * Time: 18:19
 */

namespace app\common\service\weChat;

use app\common\exceptions\AppException;
use app\common\exceptions\LockException;
use app\common\exceptions\PayException;
use app\common\lock\PayBusinessLock;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PayService;
use DI\Attribute\Inject;
use support\Container;
use support\exception\BusinessException;
use support\Log;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class WechatPayService
{
    #[Inject]
    protected WechatService $service;

    /**
     * 注入微信支付（V2）底层服务，供非 DI 容器场景（如 storage 适配器手动实例化）使用。
     * 保留 DI 语义的同时规避外部类直接修改 protected 属性的可见性问题。
     */
    public function setWechatService(WechatService $service): void
    {
        $this->service = $service;
    }

    const JSAPI = 'JSAPI';

    protected string $tradeType = 'JSAPI';

    public function setTradeType($tradeType)
    {
        $this->tradeType = $tradeType;
        return $this;
    }

    public function create(string $orderSn, string $title, string $amount, ?string $openId = null)
    {
        $app = $this->service->pay();
        $totalFee = intval($amount * 100);

        // 规范化平台：PlatformCheck 可能写入整型 0/1/2，也可能直接写入 header 字符串（app/mpapp/wxapp/h5）
        $platform = request()->platform;
        if (!is_numeric($platform)) {
            $map = ['app' => 0, 'mpapp' => 1, 'wxapp' => 2, 'h5' => 2];
            $platform = $map[$platform] ?? 1;
        }
        $platform = (int)$platform; // 0=APP, 1=小程序, 2=H5

        // 依据平台决定 trade_type（JSAPI 为默认，适用于公众号/小程序）
        $tradeType = 'JSAPI';
        if ($platform === 0) {
            $tradeType = 'APP';
        } elseif ($platform === 2) {
            $tradeType = 'MWEB';
        }

        $order = [
            'body' => $title,
            'out_trade_no' => $orderSn,
            'total_fee' => $totalFee,
            'trade_type' => $tradeType,
        ];
        // openid 仅 JSAPI（公众号/小程序）需要
        if ($tradeType === 'JSAPI') {
            $order['openid'] = $openId;
        }
        // H5(MWEB) 必须提供场景信息
        if ($tradeType === 'MWEB') {
            $domain = trim(sysConfig('basics', 'domain'), '/');
            $order['scene_info'] = json_encode([
                'h5_info' => ['type' => 'Wap', 'wap_url' => $domain, 'wap_name' => $title],
            ]);
        }

        Log::info('微信统一下单', [
            'out_trade_no' => $orderSn,
            'total_fee' => $totalFee,
            'trade_type' => $tradeType,
            'platform' => $platform,
            'has_openid' => !empty($openId),
        ]);

        $result = $app->order->unify($order);
        // 诊断日志：微信返回失败时，打印完整响应与配置摘要（不打印密钥明文）
        if (($result['return_code'] ?? '') !== 'SUCCESS' || ($result['result_code'] ?? '') !== 'SUCCESS') {
            $wc = sysConfig('wechatPay');
            Log::error('微信统一下单失败诊断', [
                'response' => $result,
                'config' => [
                    'app_id' => $wc['wechatPay_appId'] ?? '',
                    'mch_id' => $wc['wechatPay_mchId'] ?? '',
                    'key_length' => strlen($wc['wechatPay_key'] ?? ''),
                    'key_empty' => empty($wc['wechatPay_key']),
                ],
            ]);
        }
        if (!isset($result['prepay_id']) && !isset($result['mweb_url'])) {
            throw new PayException('微信统一下单失败：' . ($result['return_msg'] ?? '未知错误'));
        }

        // 按平台生成前端调起参数
        if ($tradeType === 'APP') {
            return $app->jssdk->appConfig($result['prepay_id']);
        }
        if ($tradeType === 'MWEB') {
            return $result; // 含 mweb_url，前端跳转收银台
        }
        // JSAPI：小程序用 sdkConfig(wx.requestPayment)，公众号网页用 bridgeConfig(WeixinJSBridge)
        if ($platform === 1) {
            return $app->jssdk->sdkConfig($result['prepay_id']);
        }
        return $app->jssdk->bridgeConfig($result['prepay_id']);
    }

    public function refund(string $orderSn, string $totalAmt, string $refundOrderNo, string $refundAmt, string $remark = null)
    {
        $totalAmt = intval($totalAmt * 100);
        $refundAmt = intval($refundAmt * 100);
        $options = [];
        if ($remark) {
            $options['refund_desc'] = $remark;
        }
//        Log::debug('微信退款调试参数', compact('orderSn', 'totalAmt', 'refundOrderNo', 'refundAmt', 'remark'));
        $app = $this->service->pay();
        $result = $app->refund->byOutTradeNumber($orderSn, $refundOrderNo, $totalAmt, $refundAmt, $options);
//        Log::debug('微信退款响应参数', $result);
        if ($result['return_code'] !== 'SUCCESS') {
            throw new PayException('微信通信失败');
        }
        if ($result['result_code'] !== 'SUCCESS') {
            throw new PayException($result['err_code_des']);
        }
        return $result;
    }

    public function query(string $orderSn)
    {
        $app = $this->service->pay();
        return $app->order->queryByOutTradeNumber($orderSn);
    }

    /**
     * 查询退款状态
     * 
     * V2 退款状态枚举（refund_status_0）：
     *   SUCCESS      — 退款成功
     *   REFUNDCLOSE  — 退款关闭（失败）
     *   PROCESSING   — 退款处理中
     *   CHANGE       — 转代发（退款到银行后发现用户卡异常，转由其他方式发放）
     * 
     * @param string $outRefundNo 商户退款单号
     * @return array{refund_id:string, out_refund_no:string, status:string}
     */
    public function refundQuery(string $outRefundNo): array
    {
        $app = $this->service->pay();
        $result = $app->refund->queryByOutRefundNumber($outRefundNo);

        return [
            'refund_id'     => $result['refund_id_0'] ?? '',
            'out_refund_no' => $result['out_refund_no_0'] ?? '',
            'status'        => $result['refund_status_0'] ?? '',
        ];
    }

    public function close(string $orderSn)
    {
        // 订单生成后不能马上调用关单接口，最短调用时间间隔为 5 分钟。
        $app = $this->service->pay();
        return $app->order->close($orderSn);
    }

    public function notify()
    {
        $app = $this->service->pay();

        $app->rebind('request', request());

        $response = $app->handlePaidNotify(function ($message, $fail) use ($app) {
            $outTradeNo = $message['out_trade_no'];

            // 纵深防御：回调报文中的商户号必须与本地配置一致，防止商户号错配或伪造回调
            // 签名已由 EasyWeChat 校验通过，此处再核对 mch_id，避免配置串号导致的非法入账
            $configMchId = sysConfig('wechatPay', 'wechatPay_mchId');
            if (!empty($configMchId) && isset($message['mch_id']) && (string)$message['mch_id'] !== (string)$configMchId) {
                Log::error('微信回调商户号不一致，已拒绝', [
                    'out_trade_no' => $outTradeNo,
                    'notify_mch_id' => $message['mch_id'] ?? '',
                    'config_mch_id' => $configMchId,
                ]);
                return $fail('商户号校验失败');
            }

            /** @var PayService $pay */
            $pay = Container::get(PayService::class);
            try {
                $record = $pay->getPayRecordByOutTradeNo($outTradeNo);
                if (empty($record)) {
                    Log::warning('系统查无订单信息', ['outTradeNo' => $outTradeNo]);
                    return true;
                }
                $business = $pay->getPayBusiness($record);
            } catch (\Exception $exception) {
                Log::error('微信回调获取支付业务失败', [
                    'out_trade_no' => $outTradeNo,
                    'error' => $exception->getMessage(),
                ]);
                return $fail('支付记录异常，请稍后重试');
            }

            if ($business->isSuccess() || $business->isCannel() || $business->isRefundCompleted()) { // 如果订单不存在 或者 订单已经支付过了 或者 已经取消了
                return true; // 告诉微信，我已经处理完了，订单没找到，别再通知我了
            }

            if ($message['return_code'] === 'SUCCESS') { // return_code 表示通信状态，不代表支付状态
                // 用户是否支付成功
                if ($message['result_code'] === 'SUCCESS') {

                    // 调微信的【订单查询】，确认是已经支付
                    $message = $app->order->queryByOutTradeNumber($outTradeNo);

                    $payRecord = $business->getRecord();
                    $tradeState = $message['trade_state'];
                    $transactionId = $message['transaction_id'];

                    // 金额一致性复核：微信回调 total_fee(分) 与本地本次实付金额必须一致（礼包分期取 stage_amount）
                    $notifyPaid = floatval(($message['total_fee'] ?? 0) / 100);
                    $orderInfo = json_decode($payRecord->order_info, true) ?: [];
                    $localAmount = floatval($orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? 0);
                    if ($localAmount > 0 && abs($localAmount - $notifyPaid) > 0.01) {
                        Log::error('微信回调金额不一致', [
                            'out_trade_no' => $outTradeNo,
                            'notify' => $notifyPaid,
                            'local' => $localAmount,
                        ]);
                        return $fail('支付金额校验失败');
                    }

                    $business->setTransactionId($transactionId);

                    try {
                        PayBusinessLock::business($payRecord->from_id, function () use ($tradeState, $outTradeNo, $business) {
                            // 处理交易状态
                            $this->handleTradeState($tradeState, $outTradeNo, $business);
                        });
                    } catch (\Exception $exception) {
                        if ($exception instanceof LockException) {
                            return $fail('交易处理中，请稍后再通知');
                        } else {
                            Log::error($exception, ['message' => '交易处理异常，请处理！', 'data' => compact('tradeState', 'outTradeNo')]);
                            // 业务处理失败必须返回 fail，触发微信重发，避免订单卡死
                            return $fail('交易处理异常，请稍后重试');
                        }
                    }

                    // 用户支付失败
                } elseif ($message['result_code'] === 'FAIL') {
                    Log::info(sprintf('支付回调：支付失败 outTradeNo:%s', $outTradeNo));
                }
            } else {
                Log::info(sprintf('支付回调：通信失败 outTradeNo:%s', $outTradeNo));
                return $fail('通信失败，请稍后再通知我');
            }
            return true; // 返回处理完成
        });
        return $response->getContent();
    }

    /**
     * 同步订单状态
     * @param string $outTradeNo
     * @return bool
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function syncOrderInfo(string $outTradeNo)
    {
        /** @var PayService $pay */
        $pay = Container::get(PayService::class);
        try {
            $record = $pay->getPayRecordByOutTradeNo($outTradeNo);
            if (empty($record)) {
                return false;
            }
            $business = $pay->getPayBusiness($record);
        } catch (\Exception $exception) {
            setErrLog($exception);
            return false;
        }
        $message = $this->query($outTradeNo);
        if ($message['return_code'] === 'SUCCESS') {
            if ($message['result_code'] === 'SUCCESS') {
                $tradeState = $message['trade_state'];
                // 处理交易状态
                $this->handleTradeState($tradeState, $outTradeNo, $business);
            } elseif ($message['result_code'] === 'FAIL') {
                $business->cancel();
            }
        }
        return true;
    }

    /**
     * 处理订单状态
     * @param string $tradeState
     * @param string $outTradeNo
     * @param PayBusiness $business
     * @return void
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws AppException
     * @throws DbException
     */
    private function handleTradeState(string $tradeState, string $outTradeNo, PayBusiness $business)
    {
        switch ($tradeState) {
            case 'SUCCESS': // 支付成功
                $res = $business->success();
                if ($res === false) {
                    Log::notice(sprintf('支付处理：success执行失败 outTradeNo:%s', $outTradeNo));
                }
                break;
            case 'REFUND': // 转入退款
                $res = $business->refund();
                if ($res === false) {
                    Log::notice(sprintf('支付处理：refund执行失败 outTradeNo:%s', $outTradeNo));
                }
                break;
            case 'NOTPAY': // 未支付
                break;
            case 'CLOSED': // 已关闭
                $res = $business->cancel();
                if ($res === false) {
                    Log::notice(sprintf('支付处理：cancel执行失败 outTradeNo:%s', $outTradeNo));
                }
                break;
            case 'REVOKED': // 已撤销（仅付款码支付会返回）
                break;
            case 'USERPAYING': // 用户支付中（仅付款码支付会返回）
                break;
            case 'PAYERROR': // 支付失败（仅付款码支付会返回）
                break;
            default:
        }
    }
}