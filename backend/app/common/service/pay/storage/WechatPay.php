<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/20
 * Time: 16:14
 * 
 * 升级说明（V2→V3 灰度切换）：
 * 通过 sysConfig('wechatPay')['wechatPay_useV3'] 控制通道：
 *   - 0/V2 模式：使用 WechatPayService（EasyWeChat v5 + XML + MD5）
 *   - 1/V3 模式：使用 WechatPayServiceV3（官方SDK + JSON + RSA256）
 * 切换后所有调用方（PayBusiness、PayController、PayNotifyService）无需改动代码。
 */

namespace app\common\service\pay\storage;

use app\common\exceptions\PayException;
use app\common\interfaces\PayInterface;
use app\common\service\pay\BasePay;
use app\common\service\weChat\WechatPayService;
use app\common\service\weChat\WechatPayServiceV3;
use app\common\service\weChat\WechatPayV3Config;
use support\Log;

class WechatPay extends BasePay implements PayInterface
{
    /**
     * 通道标识（/api/pay/submit 响应的 data.pay_type），供前端按枚举分发调起方式
     */
    const PAY_TYPE = 'wechat';

    /**
     * V2 支付服务实例
     */
    private ?WechatPayService $v2Service = null;

    /**
     * V3 支付服务实例（懒加载，仅在 V3 模式下初始化）
     */
    private ?WechatPayServiceV3 $v3Service = null;

    /**
     * 当前是否使用 V3 模式（初始化时缓存）
     */
    private ?bool $isV3 = null;

    public function initialization(array $config = [])
    {
    }

    /**
     * 判断当前是否为 V3 模式（懒加载+缓存）
     */
    private function useV3(): bool
    {
        if ($this->isV3 !== null) {
            return $this->isV3;
        }

        $wc = sysConfig('wechatPay');
        $this->isV3 = WechatPayV3Config::isV3Mode($wc);

        Log::info('微信支付通道选择', [
            'mode'  => $this->isV3 ? 'V3' : 'V2',
            'useV3' => $wc['wechatPay_useV3'] ?? '未配置',
        ]);

        return $this->isV3;
    }

    /**
     * 获取 V2 服务实例（惰性注入）
     */
    private function getV2Service(): WechatPayService
    {
        if ($this->v2Service === null) {
            // WechatPayService 的 WechatService 依赖通过公共 setter 注入（仅 V2 需要），
            // 避免外部类直接修改 protected 属性触发可见性报错。
            $this->v2Service = new WechatPayService();
            $this->v2Service->setWechatService(new \app\common\service\weChat\WechatService());
        }
        return $this->v2Service;
    }

    /**
     * 获取 V3 服务实例（惰性初始化，仅在首次 V3 调用时创建）
     */
    private function getV3Service(): WechatPayServiceV3
    {
        if ($this->v3Service === null) {
            $this->v3Service = new WechatPayServiceV3();
        }
        return $this->v3Service;
    }

    /**
     * @param string $outTradeNo 订单号
     * @param string $totalFee 支付金额
     * @param string $attach 回调内容
     * @param string $body 支付body
     * @param array $options 其他参数
     * @return array
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = [])
    {
        if ($this->useV3()) {
            $result = $this->getV3Service()->create($outTradeNo, $body, $totalFee, $options['openid'] ?? null);
        } else {
            $result = $this->getV2Service()->create($outTradeNo, $body, $totalFee, $options['openid'] ?? null);
        }
        // 统一补通道标识与支付流水号：前端按 data.pay_type 分发调起方式，用 data.paycode 轮询 /pay/status。
        // 纯新增字段，原有调起参数（appid/prepayid/... 或 mweb_url）仍在 data 顶层，不影响既有前端。
        $result['pay_type'] = self::PAY_TYPE;
        $result['paycode']  = $outTradeNo;
        return $result;
    }

    /**
     * 退款
     * @param string $outTradeNo
     * @param array $options
     * @return array[refund_id] 外部平台退款流水号
     * @throws PayException
     */
    public function refund(string $outTradeNo, array $options = [])
    {
        $refundOrderNo = $options['refundOrderNo'] ?? '';
        if (empty($refundOrderNo)) {
            throw new PayException('微信支付：商户退款单号不能为空：options[refundOrderNo]');
        }
        $refundAmt = $options['refundAmount'] ?? '';
        if (empty($refundAmt)) {
            throw new PayException('微信支付：退款金额不能为空：options[refundAmount]');
        }
        $totalAmt = $options['orderAmount'] ?? $refundAmt;
        $remark = $options['remark'] ?? null;

        if ($this->useV3()) {
            $result = $this->getV3Service()->refund($outTradeNo, $totalAmt, $refundOrderNo, $refundAmt, $remark);
        } else {
            $result = $this->getV2Service()->refund($outTradeNo, $totalAmt, $refundOrderNo, $refundAmt, $remark);
        }
        return ['refund_id' => $result['refund_id']];
    }

    public function query(string $outTradeNo, array $options = [])
    {
        if ($this->useV3()) {
            return $this->getV3Service()->query($outTradeNo);
        }
        return $this->getV2Service()->query($outTradeNo);
    }

    /**
     * 查询退款状态（透传 V2/V3）
     * 
     * @param string $outRefundNo 商户退款单号
     * @return array{refund_id:string, out_refund_no:string, status:string, amount?:int, success_time?:string, channel?:string}
     */
    public function refundQuery(string $outRefundNo): array
    {
        if ($this->useV3()) {
            return $this->getV3Service()->refundQuery($outRefundNo);
        }
        return $this->getV2Service()->refundQuery($outRefundNo);
    }

    public function close(string $outTradeNo, array $options = [])
    {
        if ($this->useV3()) {
            return $this->getV3Service()->close($outTradeNo);
        }
        return $this->getV2Service()->close($outTradeNo);
    }

    public function handleNotify()
    {
        if ($this->useV3()) {
            return $this->getV3Service()->notify();
        }
        return $this->getV2Service()->notify();
    }

    public function sync(string $outTradeNo, array $options = [])
    {
        if ($this->useV3()) {
            return $this->getV3Service()->syncOrderInfo($outTradeNo);
        }
        return $this->getV2Service()->syncOrderInfo($outTradeNo);
    }
}