<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/1
 * Time: 15:54
 */

namespace app\common\service\pay;

use app\common\exceptions\AppException;
use app\common\exceptions\LockException;
use app\common\exceptions\PayException;
use app\common\interfaces\PayInterface;
use app\common\interfaces\PayLogicInterface;
use app\common\lock\PayBusinessLock;
use app\common\model\pay\PayRecord;
use app\common\service\CHttpResponse;
use DI\Attribute\Inject;
use support\Container;
use support\Log;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\Model;

class PayService
{
    protected array $handles;

    /**
     * 已解析的业务处理类实例，按 paymentType 分别缓存。
     *
     * 必须按 paymentType 分别缓存，不能只缓存单个实例：PayService 在 webman
     * 中以单例形式跨请求复用，若只缓存一个 $handle，上一次请求（如 course）
     * 解析出的处理类会泄漏到下一次请求（如 shop），导致用错误的业务类查单，
     * 表现为「课程订单不存在 / 商品订单不存在」等串号问题。
     */
    private array $resolvedHandles = [];

    #[Inject]
    protected PayRecord $model;

    public function __construct()
    {
        $this->handles = config('pay.handle');
    }

    /**
     * 获取业务支付类
     * @param string $paymentType
     * @param array|null $avgs
     * @return PayLogicInterface
     * @throws AppException
     */
    public function getBusinessHandle(string $paymentType, array $avgs = null)
    {
        if (isset($this->resolvedHandles[$paymentType])) {
            return $this->resolvedHandles[$paymentType];
        }

        $class = $this->handles[$paymentType] ?? null;
        if (empty($class)) {
            throw new AppException("pay handle file not found : {$paymentType}");
        }
        if (!class_exists($class)) {
            throw new AppException($class . 'not found');
        }

        /** @var PayLogicInterface $handle */
        $handle = $avgs ? new $class(...$avgs) : new $class();

        return $this->resolvedHandles[$paymentType] = $handle;
    }

    /**
     * 检查支付模块
     * @param string $module
     * @return bool
     */
    public function checkModule(string $module)
    {
        $types = array_keys($this->handles);
        if (!in_array($module, $types)) {
            return false;
        }
        return true;
    }

    /**
     * 获取支付实例
     * @param string $channel 支付通道 wechatPay、alipay
     * @return PayInterface|BasePay|Pay
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getPayInstance(string $channel)
    {
        $chConfig = sysConfig($channel);
        if (empty($chConfig)) {
            throw new AppException('支付通道配置不存在');
        }
        foreach ($chConfig as $key => $val) {
            if (str_contains($key, $channel.'_')) {
                unset($chConfig[$key]);
                $key = str_replace($channel.'_', '', $key);
                $chConfig[$key] = $val;
            }
        }
        return Container::make(\app\common\service\pay\Pay::class, ['name' => $channel, 'config' => $chConfig]);
    }

    /**
     * 获取支付业务实例
     * @param PayRecord $record 商户交易订单号
     * @return PayBusiness
     * @throws PayException
     */
    public function getPayBusiness(PayRecord $record)
    {
        if ($record->isEmpty() || empty($record->id)) {
            throw new PayException('支付记录id是null');
        }
        return Container::make(PayBusiness::class, ['record' => $record]);
    }

    /**
     * 获取支付记录
     * @param string $outTradeNo
     * @return PayRecord|array|mixed|Model
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getPayRecordByOutTradeNo(string $outTradeNo)
    {
        return (new PayRecord())->where('paycode', $outTradeNo)->find();
    }

    /**
     * 退款
     * @param string $orderSn
     * @param int $isUserRefund 是否用户发起退款 0-否 1-是
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function refund(string $orderSn, int $isUserRefund = 0)
    {
        $payRecordService = new PayRecordService();

        // 是否退款处理中
        $res = $payRecordService->checkIsRefundIng($orderSn);
        if ($res) {
            return res()->fail('订单退款处理中，请勿重复提交');
        } else {
            // 是否已支付
            $list = $payRecordService->getOrderPayList($orderSn);
            if (empty($list) || $list->isEmpty()) {
                return res()->fail('订单支付记录不存在');
            }
            // 是用户发起退款，且支付方式不为余额、积分、微信、支付宝，则不允许直接退款
            if($isUserRefund == 1 && !in_array($list[0]['payment'], [1, 2, 3, 100, 101])){
                return res()->fail('该支付方式需通过平台处理取消，请联系在线客服。');
            }
        }

        # 使用业务订单号，查询对应的已支付记录（可能存在多条），使用业务数据锁，轮询退款
        # 系统退款是按业务单进行退款，而不是支付记录
        # 业务单在组合支付的情况下，会有多条支付记录

        try {
            PayBusinessLock::business($orderSn, function () use ($list) {
                $refundService = new PayRefundService();
                /** @var PayRecord $item */
                foreach ($list as $record) {
                    $business = $this->getPayBusiness($record);
                    if (!$business->isSuccess()) { // 如果订单不是已支付
                        continue;
                    }
                    // 已退款完成的记录直接跳过，防止重复退款（远程退款为异步回调完成）
                    $refundInfo = $refundService->getRefundAmountInfoById($record->id);
                    if ($refundInfo
                        && $refundInfo['amount_total'] > 0
                        && abs($refundInfo['amount_total'] - $refundInfo['amount_refund_total']) < 0.01
                    ) {
                        Log::info('退款跳过：记录已全额退款', ['pay_record_id' => $record->id]);
                        continue;
                    }
                    setErrLog('开始退款');
                    $business->refund();
                }
            });
        } catch (\Exception $exception) {
            if ($exception instanceof LockException) {
                return res()->success('订单有交易进行中，请稍后重试');
            }
            setErrLog($exception);
            $msg = $exception instanceof PayException
                ? '退款提交失败: ' . $exception->getMessage()
                : '退款提交失败，请稍后重试';
            return res()->fail($msg);
        }

        // 查看所有的支付记录是否都退完了
        $res = $payRecordService->checkIsRefund($orderSn);
        if ($res) {
            return res()->success(null, '退款已完成');
        }
        return res()->success(null, '退款已提交'); // 查看结果
    }

}