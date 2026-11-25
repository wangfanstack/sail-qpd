<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/14
 * Time: 17:03
 */

namespace app\common\service\pay;

use app\common\exceptions\AppException;
use app\common\exceptions\LockException;
use app\common\exceptions\PayException;
use app\common\interfaces\PayLogicInterface;
use app\common\lock\PayBusinessLock;
use app\common\model\pay\PayRecord;
use app\common\model\pay\PayRefundRecord;
use app\common\service\mall\MallOrderService;
use DI\Attribute\Inject;
use support\Log;
use support\exception\BusinessException;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\facade\Db;

class PayBusiness
{
    /**
     * 商户交易订单号
     * @var string
     */
    protected string $outTradeNo = '';

    /**
     * 外部交易流水号
     * @var string
     */
    protected string $transactionId = '';

    protected string $fromTable;

    protected PayRecord $record;

    #[Inject]
    protected PayService $payService;

    #[Inject]
    protected PayRecordService $payRecordService;

    /**
     * 支付模块
     * @var string
     */
    protected string $module;

    /**
     * 支付业务类
     * @var PayLogicInterface
     */
    protected $handle;

    const TRADE_ING = 0; // 交易中
    const TRADE_AUDITS = 1; // 交易审核中
    const TRADE_SUCCESS = 2; // 交易成功
    const TRADE_CANCEL = 3; // 交易取消
    const TRADE_REFREDING = 4; // 退款处理中
    const TRADE_FAIL_AUDITS = 5; // 交易审核失败
    const TRADE_CLOSED = 6; // 交易关闭（超时未支付）

    /**
     * 凭据类线下支付方式（需用户转账/扫码付款后上传支付凭据 + 后台人工审核）：
     * 对公转账 103、银行卡汇款 104、微信扫码 106、支付宝扫码 107。
     *
     * 与其它支付方式的两点差异：
     * 1) 识别码（paycode）按「订单 + 支付方式」幂等复用，重复发起不换码、不重复建记录；
     * 2) 待支付记录**不设自动过期**（用户可能先转账、稍后再回 App 上传凭据），
     *    仅在用户切换支付方式或支付金额变化时失效（见 PayRecordService::cancelStalePendingRecords）。
     */
    const OFFLINE_PAYMENTS = [103, 104, 106, 107];

    /**
     * @param PayRecord $record 支付记录
     */
    public function __construct(PayRecord $record)
    {
        $this->record = $record;
        $this->initialization();
    }

    protected function initialization()
    {
        $record = $this->getRecord();
        setErrLog(json_encode($record));
        $this->fromTable = $from_table = $record['from_table'];
        $config = config('pay.area_table');
        $area = array_flip($config);
        $this->module = $area[$from_table]; // 解析支付模块
    }

    /**
     * 设置外部交易流水号
     * @param string $transactionId
     * @return $this
     */
    public function setTransactionId(string $transactionId)
    {
        $this->transactionId = $transactionId;
        return $this;
    }

    /**
     * 获取业务支付类
     * @return PayLogicInterface
     * @throws AppException
     */
    public function getHandle(): PayLogicInterface
    {
        if (isset($this->handle)) {
            return $this->handle;
        }
        return $this->handle = $this->payService->getBusinessHandle($this->module);
    }

    /**
     * @return PayRecord
     */
    public function getRecord()
    {
        return $this->record;
    }

    /**
     * 是否支付完成
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function isPaymentCompleted()
    {
        $record = $this->getRecord();
        return $this->payRecordService->checkIsPay($record->from_id, $this->fromTable);
    }

    /**
     * 是否为礼包分期订金阶段（paid_stage=0，本次支付为订金）
     * 该阶段支付成功（含扫码支付审核通过）后，仍需执行业务 success()，
     * 将订单从"待审核/待支付"恢复为"待付尾款"(status=0, paid_stage=1)，否则用户无法发起尾款支付。
     * 仅覆盖 paid_stage=0：paid_stage=1 为尾款阶段，付清后 isPaymentCompleted 自会触发，
     * 不在此处放行，避免"礼包尾款已付但组合中普通子单未付"的异常提交被误判为订金导致重复收款。
     * @param string $orderSn
     * @return bool
     */
    protected function isGiftDepositStage(string $orderSn): bool
    {
        if (!$orderSn) {
            return false;
        }
        try {
            // 与 ShopBusiness::before/success 一致的订单查询（MallOrderService）。
            // 注意：未删除订单的 del_time 为 NULL（下单不写入，删除/取消时才写时间戳），
            // 不能使用 del_time=0 过滤，否则查不到订单导致订金阶段被漏判，订单卡在"待审核"。
            $orders = (new MallOrderService())->getOrderList($orderSn);
            foreach ($orders as $order) {
                // 礼包（is_gift，含历史商品礼包2/算力礼包3）且处于订金阶段（paid_stage=0）
                if (\app\common\service\mall\GiftOrderHelper::isGiftOrder($order)
                    && isset($order['paid_stage'])
                    && (int)$order['paid_stage'] === 0) {
                    return true;
                }
            }
        } catch (\Exception $exception) {
            setErrLog($exception);
        }
        return false;
    }

    /**
     * 是否退款完成
     * @return bool
     */
    public function isRefundCompleted()
    {
        $record = $this->getRecord();
        if ($record->status != self::TRADE_REFREDING) {
            return false;
        }
        $refundService = new PayRefundService();
        $info = $refundService->getRefundAmountInfoById($record->id);
        return (bool)$info['amount_total'] == $info['amount_refund_total'];
    }

    /**
     * 审核中
     * @return bool
     */
    public function audits()
    {
        return $this->getRecord()->data(['status' => self::TRADE_FAIL_AUDITS])->save();
    }

    /**
     * 审核失败
     * @return bool
     */
    public function auditsFail()
    {
        return $this->getRecord()->data(['status' => self::TRADE_AUDITS])->save();
    }

    /**
     * 交易成功
     * @return bool
     * @throws AppException
     * @throws BusinessException
     */
    public function success()
    {
        $handle = $this->getHandle();
        $payRecordInfo = $this->getRecord();

        $payment = [[$payRecordInfo['payment'], $payRecordInfo['finish'], $payRecordInfo['amount']]];
        //外部支付币种
        $outCoins = arrConfig()->getParam('outside_coin');
        $outCoinsIds = array_keys($outCoins);
        if (!in_array($payRecordInfo['payment'], $outCoinsIds)) {
            $status = 1;
        } else {
            $status = 0;
        }
        $checkResult = [
            ['status' => $status, 'rate' => $payRecordInfo['rate'], 'payMoney' => $payRecordInfo['finish']]
        ];

        $params = []; //回调无法取得前台提交的附加信息 将其置空

        $orderInfo = json_decode($payRecordInfo['order_info'], true) ?: [];
        // 本次实付金额（礼包分期取 stage_amount，普通订单回退 pay_amount）
        $payAmount = $orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? 0;

        $user = $this->getOrderUser();
        $uid = $user['uid'];
        $orderSn = $user['orderSn'];

        $isPay = false;
        try {
            Db::transaction(function () use ($handle, $payRecordInfo, $uid, $orderSn, $payment, $payAmount, $checkResult, &$isPay) {
                // 支付记录 设置 支付成功
                $payRecordInfo->status = self::TRADE_SUCCESS;
                // 记录实际支付时间（毫秒时间戳），幂等：仅首次置成功时写入，重复回调/重复审核不覆盖
                if ((int)$payRecordInfo->getOrigin('status') !== self::TRADE_SUCCESS) {
                    $payRecordInfo->pay_time = msectime();
                }
                if ($this->transactionId) {
                    $transactionId = $this->transactionId;
                    $payRecordInfo->payment_info = Db::raw("JSON_SET(payment_info, '$.transaction_id', '{$transactionId}')");
                }
                $status = $payRecordInfo->save();
                if (!$status) {
                    throw new PayException(sprintf('统一支付：更新支付记录已支付失败 outTradeNo:%s', $this->outTradeNo));
                }

                // 是否已支付完成（订单全额付清）
                $isPay = $this->isPaymentCompleted();

                // 礼包分期订金阶段（已付订金未付清）：仍需执行业务 success()
                $needHandle = $isPay || $this->isGiftDepositStage($orderSn);

                if ($needHandle) {
                    $handleResult = $handle->success($uid, $payment, $orderSn, $payAmount, $checkResult);
                    if ($handleResult->isFail()) {
                        throw new PayException(sprintf('统一支付：业务执行支付成功(success) 失败 outTradeNo:%s', $this->outTradeNo));
                    }
                }
            });
        } catch (\Throwable $exception) {
            setErrLog($exception);
            return false;
        }

        if ($isPay) {
            $res = $handle->after($uid, $payment, $orderSn, $params);
            if ($res->isFail()) {
                setErrLog(sprintf('统一支付：业务执行支付之后(after) 失败 outTradeNo:%s', $this->outTradeNo));
            }
        }

        return true;
    }

    /**
     * 交易取消
     * @return bool
     */
    public function cancel()
    {
        return $this->getRecord()->data(['status' => self::TRADE_CANCEL])->save();
    }

    /**
     * 交易退款发起 （同步&异步）
     * @return bool
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function refund()
    {
        $handle = $this->getHandle();
        $payRecordInfo = $this->getRecord();

        $channel = $payRecordInfo['channel'] ?? '';

        //外部支付币种
        $outCoins = arrConfig()->getParam('outside_coin');
        $outCoinsIds = array_keys($outCoins);

        // 外部支付判定：
        // 1) payment 在 outside_coin 中 → 外部支付
        // 2) channel 非空（如 wechatPay/alipay）→ 兜底按外部支付处理，防止 outside_coin 配置变更导致原路退回失败路由到余额
        $isOutCoin = in_array($payRecordInfo['payment'], $outCoinsIds);
        if (!$isOutCoin && !empty($channel)) {
            $isOutCoin = true;
            Log::warning('退款路由兜底：payment 不在 outside_coin 但 channel 非空，按外部支付处理', [
                'pay_record_id' => $payRecordInfo->id,
                'payment'       => $payRecordInfo['payment'],
                'channel'       => $channel,
            ]);
        }

        $user = $this->getOrderUser();
        $uid = $user['uid'];
        $orderSn = $user['orderSn'];

        $orderInfo = json_decode($payRecordInfo['order_info'] ?? '', true);
        if (!is_array($orderInfo)) {
            $orderInfo = [];
        }
        $paymentInfo = json_decode($payRecordInfo['payment_info'] ?? '', true);
        if (!is_array($paymentInfo)) {
            $paymentInfo = [];
        }

        $refundModel = new PayRefundRecord();

        // 远端退款失败原因：事务提交后向上抛出，保证"异常标记 + 状态回滚"已落库
        $refundFailedMsg = '';

        try {
            Db::transaction(function () use ($handle, $payRecordInfo, $isOutCoin, $uid, $orderSn, $orderInfo, $paymentInfo, $refundModel, &$refundFailedMsg) {
                # 防止重复退款：若已存在全额成功的退款记录，直接跳过
                $refundService = new PayRefundService();
                $refundInfo = $refundService->getRefundAmountInfoById($payRecordInfo->id);
                if ($refundInfo
                    && $refundInfo['amount_total'] > 0
                    && abs($refundInfo['amount_total'] - $refundInfo['amount_refund_total']) < 0.01
                ) {
                    Log::info('退款跳过：记录已全额退款', ['pay_record_id' => $payRecordInfo->id]);
                    return true;
                }

                // 若已存在PROCESSING状态的退款记录，跳过避免重复发起远程退款
                $existingRefund = $refundModel->where('pay_record_id', $payRecordInfo->id)
                    ->where('status', PayRefundService::REFUND_PROCESSING)
                    ->find();
                if ($existingRefund) {
                    Log::info('退款跳过：记录已有退款处理中', ['pay_record_id' => $payRecordInfo->id]);
                    return true;
                }

                # 由系统内部 调起 初始写入 退款处理中！！！
                # 通过外部回调拉起 不需要重新更新支付记录状态 写入退款记录！！！

                if ($payRecordInfo->status != self::TRADE_REFREDING) {
                    // 支付记录 设置 退款中
                    $payRecordInfo->status = self::TRADE_REFREDING;
                    $status = $payRecordInfo->save();
                    if (!$status) {
                        throw new PayException(sprintf('统一支付：更新支付记录已退款失败 outTradeNo:%s', $this->outTradeNo));
                    }

                    $refundOutTradeNo = createOrderSn();
                    if (isset($paymentInfo['transaction_id']) && $paymentInfo['transaction_id']) {
                        $refundModel->transaction_id = $paymentInfo['transaction_id'];
                    }
                    // 写入退款记录
                    $refundModel->pay_record_id = $payRecordInfo->id;
                    $refundModel->out_refund_no = $refundOutTradeNo;
                    $refundModel->out_trade_no = $payRecordInfo->paycode;
                    // 礼包分期：订单总额语义在 pay_amount，单笔退款对应阶段金额（stage_amount），普通订单回退 pay_amount
                    $refundModel->amount_total = $orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? $payRecordInfo->finish;
                    $refundModel->amount_refund = $payRecordInfo->finish;
                    $refundModel->currency = 'CNY';
                    $refundModel->status = PayRefundService::REFUND_PROCESSING;
                    $refundModel->channel = 'ORIGINAL';
                    $res = $refundModel->save();
                    if (!$res) {
                        throw new AppException('写入退款记录信息错误');
                    }
                    $refundInfo = $refundModel;
                } else {
                    $refundModel = new PayRefundRecord();
                    $refundInfo = $refundModel->where('pay_record_id', $payRecordInfo->id)->find();
                }

                setErrLog('将支付记录退款');
                if ($isOutCoin) {
                    # 远端退款
                    # 如果多条外部平台退款的情况，已经成功退了一条，剩下的报失败或异常也要继续写记录 ！！！
                    try {
                        setErrLog('远端退款');
                        $this->refundByRemote($refundInfo);
                    } catch (\Exception $exception) {
                        $refundFailedMsg = $exception->getMessage();
                        setErrLog(sprintf('远端退款失败 refundOutTradeNo:%s', $refundModel->out_refund_no), $exception);

                        if ($refundInfo) {
                            $safeReason = mb_convert_encoding($exception->getMessage(), 'UTF-8', 'UTF-8,GBK,GB2312');
                            if ($safeReason === false || $safeReason === '') {
                                $safeReason = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string)$exception->getMessage());
                            }
                            $refundInfo->abnormal_reason = $safeReason;
                            $refundInfo->status = PayRefundService::REFUND_ABNORMAL;
                            try {
                                $refundInfo->save();
                            } catch (\Exception $saveEx) {
                                setErrLog(sprintf('退款异常记录写入失败 refundOutTradeNo:%s', $refundModel->out_refund_no), $saveEx);
                            }
                        }

                        $refundAmountInfo = $refundService->getRefundAmountInfoById($payRecordInfo->id);
                        $hasSuccessRefund = is_array($refundAmountInfo) && ($refundAmountInfo['amount_refund_total'] ?? 0) > 0;
                        if (!$hasSuccessRefund && $payRecordInfo->status == self::TRADE_REFREDING) {
                            $payRecordInfo->status = self::TRADE_SUCCESS;
                            $payRecordInfo->save();
                        }
                    }
                } else {
                    # 平台退款
                    # TODO 后期需要观察这里的金额单位 是否需要对人民币金额 进行转换 对应币种金额
                    $this->refundByPlatform($uid, $payRecordInfo->payment, $payRecordInfo->finish, $refundInfo);
                }

                $isCompleted = $this->isRefundCompleted();
                if ($isCompleted) {
                    $handleResult = $handle->refund($uid, $orderSn);
                    if ($handleResult->isFail()) {
                        throw new PayException(sprintf('统一支付：业务执行支付成功(success) 失败 outTradeNo:%s', $this->outTradeNo));
                    }
                }
            });
        } catch (\Throwable $exception) {
            setErrLog($exception);
            return false;
        }

        // 远端退款失败：异常标记与状态回滚已随事务提交落库，
        // 此时再向上抛出失败原因，让 PayService::refund() 返回 fail，
        // 避免上层（退货单/订单）误判为退款成功
        if ($refundFailedMsg !== '') {
            throw new PayException($refundFailedMsg);
        }
        return true;
    }

    /**
     * 平台退款
     * @param int $uid
     * @param int $coinId 平台币种id
     * @param int|float $refundAmount 币种实际退款金额
     * @param PayRefundRecord $refundInfo
     * @return void
     * @throws AppException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function refundByPlatform(int $uid, int $coinId, int|float $refundAmount, PayRefundRecord $refundInfo)
    {
        $typeCode = config('pay.refundTransactionId');
        $refundOutTradeNo = $refundInfo->out_refund_no;
        account($uid)->typeCode($typeCode)->coinId($coinId)->fromId($refundOutTradeNo)->send($refundAmount);
        $refundInfo->status = PayRefundService::REFUND_SUCCESS;
        $refundInfo->save();
    }

    /**
     * 远端平台退款
     * @return void
     * @throws AppException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws PayException
     */
    private function refundByRemote(PayRefundRecord $refundInfo)
    {
        $payRecordInfo = $this->getRecord();
        $channel = $payRecordInfo->channel;
        if (empty($channel)) {
            throw new PayException(sprintf('外部支付通道为空，无法发起远程退款 outTradeNo:%s', $payRecordInfo->paycode));
        }
        $instance = $this->payService->getPayInstance($channel);
        $options = [
            'orderAmount' => $refundInfo->amount_total,
            'refundOrderNo' => $refundInfo->out_refund_no,
            'refundAmount' => $refundInfo->amount_refund,
            'remark' => $refundInfo->remark,
            'payRecordInfo' => $payRecordInfo->toArray(),
            'refundInfo' => $refundInfo->toArray()
        ];

        # 存在返回值 且 没有异常，表明退款成功
        # 不存在返回值 表明需要回调中处理退款结果和写入退款流水号
        $res = $instance->refund($payRecordInfo->paycode, $options);
        if ($res) {
            $refundInfo->status = PayRefundService::REFUND_SUCCESS;
            $refundInfo->refund_id = $res['refund_id'] ?? '';
            $refundInfo->save();
        }
    }

    /**
     * 是否已支付
     * @return bool
     */
    public function isSuccess()
    {
        return $this->record['status'] == self::TRADE_SUCCESS;
    }

    /**
     * 是否已取消
     * @return bool
     */
    public function isCannel()
    {
        return $this->record['status'] == self::TRADE_CANCEL;
    }

    /**
     * 待支付支付记录的超时关闭时长（分钟）
     *
     * 口径：非凭据类支付方式（线上支付/其它发起后即待回调的方式）取商城订单倒计时
     * `sysConfig('shop','cancel_time')`，与订单可支付时长保持一致；
     * 凭据类线下支付（self::OFFLINE_PAYMENTS）不自动过期，故本值对其不生效。
     *
     * @return int 分钟数（配置缺失时兜底 30）
     */
    public static function pendingRecordExpireMinutes(): int
    {
        $minutes = (int)sysConfig('shop', 'cancel_time');
        return $minutes > 0 ? $minutes : 30;
    }

    /**
     * 扫描并关闭超时未支付订单（供定时任务调用）
     * 仅处理状态为"交易中(待支付)"且创建时间超过 $expireMinutes 分钟的支付记录，
     * 将其置为"关闭"，释放支付资源，避免脏数据堆积与重复支付。
     * 凭据类线下支付（103/104/106/107）不参与超时关闭：用户可能先转账、稍后再上传凭据，
     * 若提前关闭，用户上传时会提示"已取消或已超时关闭"，只能重新发起（见 uploadPaymentVoucher）。
     * @param int $expireMinutes 超时分钟数，默认取商城订单倒计时
     * @return int 受影响记录数
     */
    public static function closeExpiredPayments(int $expireMinutes = 0): int
    {
        // pay_record.create_time 是 bigint(13) 毫秒时间戳（非 datetime），
        // 原实现用 date('Y-m-d H:i:s') 与之比较：MySQL 会把字符串转成数字 2026，
        // 条件恒不成立（create_time ≈ 1.7e12），任务实际从不生效。这里改用毫秒时间戳比较。
        $expireMinutes = $expireMinutes > 0 ? $expireMinutes : self::pendingRecordExpireMinutes();
        $expireAt = msectime() - $expireMinutes * 60 * 1000;
        return (new PayRecord())
            ->where('status', self::TRADE_ING)
            ->whereNotIn('payment', self::OFFLINE_PAYMENTS)
            ->where('create_time', '<', $expireAt)
            ->update(['status' => self::TRADE_CLOSED]);
    }

    /**
     * 根据订单获取用户信息
     * @return array|false
     */
    public function getOrderUser()
    {
        $isMerge = $this->record['is_merge'];
        $fromId = $this->record['from_id'];

        try {
            $model = Db::name($this->record['from_table'])->where(function (Query $query) use ($fromId, $isMerge) {
                $query->where('order_sn', $fromId);
                if ($isMerge) {
                    $query->whereOr('merge_order_no', $fromId);
                }
            })->whereNull('del_time')
                ->find();

            // 模型查询空时调用自定义callback获取uid、order_sn
            if (empty($model)) {
                $res = $this->getHandle()->callback($fromId, $this->record);
                if ($res->isFail()) {
                    return false;
                }
                $data = $res->getData();
                $uid = $data['uid'];
                $orderSn = $data['order_sn'];
            } else {
                $uid = $model['uid'] ?? 0;
                $orderSn = $model['order_sn'] ?? '';
            }
        } catch (\Exception $exception) {
            setErrLog($exception);
            return false;
        }
        return compact('uid', 'orderSn');
    }

    /**
     * 同步订单信息
     * @param bool $force
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws PayException
     */
    public function syncOrderInfo(bool $force = false)
    {
        $payRecord = $this->getRecord();
        $outTradeNo = $payRecord->paycode;
        if ($force === false) {
            $business = $this->payService->getPayBusiness($payRecord);
            if ($business->isSuccess() || $business->isCannel()) { // 如果订单不存在 或者 订单已经支付过了 或者 已经取消了
                return true;
            }
        }
        $channel = $payRecord['channel'] ?? '';
        if (empty($channel)) {
            throw new PayException(sprintf('内部支付无需同步订单状态 outTradeNo:%s', $outTradeNo));
        }
        $instance = $this->payService->getPayInstance($channel); // 获取支付通道实例

        // 无异常视为成功
        try {
            PayBusinessLock::business($payRecord->from_id, function () use ($instance, $outTradeNo) {
                $instance->sync($outTradeNo);
            });
        } catch (\Exception $exception) {
            if (!$exception instanceof LockException) {
                setErrLog($exception);
            }
            return false;
        }
        return true;
    }
}