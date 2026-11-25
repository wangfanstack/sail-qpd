<?php

namespace app\common\pay\business;

use app\common\constants\course\CourseErrorCode;
use app\common\interfaces\PayLogicInterface;
use app\common\model\course\CourseOrder;
use app\common\model\course\UserCourseBenefit;
use app\common\model\pay\PayRecord;
use app\common\service\CHttpResponse;
use app\common\service\pay\PayBusiness;
use support\exception\BusinessException;
use think\facade\Db;

/**
 * 课程订单支付业务类（PayLogicInterface）
 * 接入统一支付体系：下单建 course_order → PayService 创建 pay_record → 回调 success 开通权益。
 */
class CourseBusiness implements PayLogicInterface
{
    public function payment($uid, $orderSn, $params): CHttpResponse
    {
        $order = (new CourseOrder())->where('order_sn', $orderSn)->whereNull('del_time')->find();
        if (empty($order)) {
            return res()->fail('课程订单不存在', CourseErrorCode::ORDER_NOT_FOUND);
        }
        // 支付发起拦截（第二道防线）：归属 + 已购校验
        $guard = $this->assertNotPurchased($uid, $order);
        if ($guard !== null) {
            return $guard;
        }
        // 凭据审核中拦截：线下扫码/汇款等已提交凭据待人工审核时，禁止再次拉起收银台
        $guard = $this->assertNoAuditingVoucher($orderSn);
        if ($guard !== null) {
            return $guard;
        }
        return res()->success([
            'finish' => (float)$order['pay_amount'],
        ]);
    }

    public function before($uid, $payment, $orderSn, $params): CHttpResponse
    {
        $order = (new CourseOrder())->where('order_sn', $orderSn)->whereNull('del_time')->find();
        if (empty($order)) {
            return res()->fail('课程订单不存在', CourseErrorCode::ORDER_NOT_FOUND);
        }
        // 订单归属校验：防止通过统一支付入口操作他人订单（越权/串单）
        if ((int)$order['uid'] !== (int)$uid) {
            return res()->fail('无权操作该订单', CourseErrorCode::ORDER_FORBID_PAY);
        }
        $status = (int)$order['status'];
        if ($status === CourseOrder::STATUS_PAID) {
            return res()->fail('订单已支付', CourseErrorCode::ORDER_PAID);
        }
        if ($status === CourseOrder::STATUS_CANCELLED) {
            return res()->fail('订单已取消', CourseErrorCode::ORDER_CLOSED);
        }
        if ($status === CourseOrder::STATUS_CLOSED) {
            return res()->fail('订单已关闭', CourseErrorCode::ORDER_CLOSED);
        }
        // 支付发起拦截（第二道防线）：已购时禁止再次发起支付，避免"先付新单、再付旧单"重复扣款
        $guard = $this->assertNotPurchased($uid, $order);
        if ($guard !== null) {
            return $guard;
        }
        // 凭据审核中拦截：课程订单状态机没有「审核中」态（保持 0=待支付），
        // 必须依据支付记录的 TRADE_AUDITS 状态挡住二次支付，否则用户在人工审核期间
        // 可用余额/其他渠道再付一次，造成重复扣款。
        $guard = $this->assertNoAuditingVoucher($orderSn);
        if ($guard !== null) {
            return $guard;
        }
        $amount = (float)$order['pay_amount'];
        $courseName = (string)($order['course_name'] ?? '课程');
        return res()->success([
            'fromId'       => $orderSn,
            'pay_amount'   => $amount,
            'stage_amount' => $amount,
            'subject'      => '课程购买',
            'goods_name'   => $courseName,
            'is_merge'     => 0,
        ]);
    }

    public function after($uid, $payment, $orderSn, $params): CHttpResponse
    {
        return res()->success();
    }

    /**
     * 支付成功（外部事务内调用，禁止再开事务）
     *
     * 防重复购买（第三道闸门）：先占权益、后标订单。
     *  1) 锁定用户行，串行化同一用户的课程支付，关闭并发窗口；
     *  2) 以「权益表唯一键 uid+course_id」为原子闸门：权益抢占成功后才标记订单已支付；
     *  3) 若权益已被其他订单开通（重复购买）：
     *     - 内部支付（余额/积分）：返回失败 → 外层事务回滚，资金不扣、订单不变；
     *     - 外部支付（微信/支付宝）资金已到账：标记订单已支付 + 流水打标 + 告警，转人工退款。
     */
    public function success($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse
    {
        $order = (new CourseOrder())->where('order_sn', $orderSn)->whereNull('del_time')->find();
        if (empty($order)) {
            throw new BusinessException('课程订单不存在');
        }
        // 订单归属校验：杜绝他人订单被标记已支付（越权/串单）
        if ((int)$order['uid'] !== (int)$uid) {
            throw new BusinessException('课程订单与支付用户不匹配');
        }
        if ((int)$order['status'] === CourseOrder::STATUS_PAID) {
            // 已处理过：默认幂等返回；仅当权益记录完全缺失（历史"已支付未开通"脏数据）时补开通后返回。
            // 不进入下方流程，避免回调重试覆盖原 pay_time；也不覆盖"存在但 status=0（被回收）"的记录，
            // 避免误恢复运营回收的权益。
            $benefitExists = (new UserCourseBenefit())->where('uid', $uid)
                ->where('course_id', (int)$order['course_id'])
                ->whereNull('del_time')
                ->count();
            if ($benefitExists) {
                return res()->success();
            }
            setErrLog(sprintf(
                '[ALERT][COURSE_BENEFIT_MISSING] 订单已支付但无权益记录，回调重试补开通 uid=%s order_sn=%s',
                (string)$uid,
                $orderSn
            ));
            Db::name('users')->where('id', $uid)->lock(true)->find();
            try {
                // 补开通（唯一键 uid+course_id 保证并发下仅一路写入成功）
                (new UserCourseBenefit())->insertAuto([
                    'uid'         => $uid,
                    'course_id'   => (int)$order['course_id'],
                    'source'      => UserCourseBenefit::SOURCE_BUY,
                    'source_sn'   => $orderSn,
                    'status'      => UserCourseBenefit::STATUS_VALID,
                    'expire_time' => 0,
                    'create_time' => msectime(),
                    'update_time' => msectime(),
                ]);
            } catch (\Throwable $e) {
                // 并发下已被另一路补写：唯一键兜底，忽略
                setErrLog('[COURSE_BENEFIT_MISSING] 补开通权益并发冲突已忽略 order_sn=' . $orderSn, $e);
            }
            return res()->success();
        }

        $courseId = (int)$order['course_id'];
        $now = msectime();

        // 纵深防御（fail-fast）：本次支付金额须覆盖订单应付金额，不足额直接终止，不写入任何数据
        // （统一支付层已校验，此处兜底防脏数据/异常透传；放在权益写入前，避免依赖外层事务回滚）
        if ((float)$payAmount > 0 && (float)$payAmount + 0.01 < (float)$order['pay_amount']) {
            setErrLog(sprintf(
                '[ALERT][COURSE_PAY_AMOUNT_MISMATCH] order_sn=%s 应付=%s 本次支付=%s',
                $orderSn,
                (string)$order['pay_amount'],
                (string)$payAmount
            ));
            throw new BusinessException('课程订单支付金额不足，已终止开通权益');
        }

        // 用户行锁：与下单/支付发起串行化，防止并发支付绕过闸门
        Db::name('users')->where('id', $uid)->lock(true)->find();

        $benefitModel = new UserCourseBenefit();
        $benefit = $benefitModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->whereNull('del_time')
            ->find();

        if (!empty($benefit)) {
            if ((int)$benefit['status'] === UserCourseBenefit::STATUS_VALID) {
                // 本单此前已开通（异常中断后重试）→ 幂等放行；否则属重复购买
                if (!$this->isBenefitOpenedByOrder($benefit, $orderSn)) {
                    return $this->handleDuplicatePurchase($order, $benefit, $orderSn, $payment, $checkResult);
                }
            } else {
                // 失效权益（被回收）→ 重新激活为有效，属正常再次购买
                $benefit->save([
                    'status'      => UserCourseBenefit::STATUS_VALID,
                    'source'      => UserCourseBenefit::SOURCE_BUY,
                    'source_sn'   => $orderSn,
                    'expire_time' => 0,
                    'update_time' => $now,
                ]);
            }
        } else {
            try {
                // 原子抢占：唯一键 uid+course_id 保证并发下仅一路写入成功
                $benefitModel->insertAuto([
                    'uid'         => $uid,
                    'course_id'   => $courseId,
                    'source'      => UserCourseBenefit::SOURCE_BUY,
                    'source_sn'   => $orderSn,
                    'status'      => UserCourseBenefit::STATUS_VALID,
                    'expire_time' => 0,
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
            } catch (\Throwable $e) {
                // 唯一键冲突兜底（并发下权益已被另一路写入）：复查后按重复购买处理
                $again = $benefitModel->where('uid', $uid)
                    ->where('course_id', $courseId)
                    ->whereNull('del_time')
                    ->find();
                if (empty($again)) {
                    throw $e;
                }
                if ((int)$again['status'] === UserCourseBenefit::STATUS_VALID
                    && !$this->isBenefitOpenedByOrder($again, $orderSn)) {
                    return $this->handleDuplicatePurchase($order, $again, $orderSn, $payment, $checkResult);
                }
            }
        }

        // 权益抢占成功后才标记订单已支付，保证"资金=权益"一致
        $order->save([
            'status'      => CourseOrder::STATUS_PAID,
            'pay_time'    => $now,
            'pay_type'    => is_array($payment) ? (int)($payment[0][0] ?? 0) : 0,
            'update_time' => $now,
        ]);

        return res()->success();
    }

    public function failed($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse
    {
        return res()->success();
    }

    public function callback($fromId, $payRecordInfo): CHttpResponse
    {
        $order = (new CourseOrder())->where('order_sn', $fromId)->whereNull('del_time')->find();
        if (empty($order)) {
            return res()->fail('课程订单不存在');
        }
        return res()->success([
            'uid'      => (int)$order['uid'],
            'order_sn' => $order['order_sn'],
        ]);
    }

    /**
     * 课程不支持退款（需求明确"不支持退款"）
     */
    public function refund(int $uid, string $orderSn)
    {
        // 课程不支持退款：必须显式失败，让统一退款流程回滚，避免"流水已退款、订单仍已支付、权益未回收"
        $order = (new CourseOrder())->where('order_sn', $orderSn)->whereNull('del_time')->find();
        if (!empty($order)) {
            throw new BusinessException('课程订单不支持退款，请走平台人工流程');
        }
        return res()->success();
    }

    /**
     * 支付凭据审核中校验：存在「审核中」支付记录时禁止再次发起支付。
     *
     * 场景：微信/支付宝扫码（106/107，线下）等外部支付，提交支付凭据后支付记录置为
     * TRADE_AUDITS（1=审核中），等待后台人工审核。课程订单状态机没有「审核中」态
     * （见 CourseOrder::STATUS_MAP），订单仍为 0=待支付，若不拦截则审核期间可再次支付。
     *
     * @param string $orderSn
     * @return CHttpResponse|null null=无审核中记录；非 null=拦截响应（由调用方直接返回）
     */
    private function assertNoAuditingVoucher(string $orderSn): ?CHttpResponse
    {
        $auditing = (new PayRecord())->where('from_id', $orderSn)
            ->where('from_table', 'course_order')
            ->where('status', PayBusiness::TRADE_AUDITS)
            ->find();
        if (!empty($auditing)) {
            return res()->fail('支付凭据审核中，请等待审核结果', CourseErrorCode::ORDER_AUDITING);
        }
        return null;
    }

    /**
     * 支付前置防重复购买校验（统一"已购"口径）：订单归属 + 有效权益 + 同课程其他已支付订单。
     *
     * @return CHttpResponse|null null=校验通过；非 null=拦截响应（由调用方直接返回）
     */
    private function assertNotPurchased($uid, $order)
    {
        // 订单归属校验：防止越权/串单
        if ((int)$order['uid'] !== (int)$uid) {
            return res()->fail('无权操作该订单', CourseErrorCode::ORDER_FORBID_PAY);
        }

        $courseId = (int)$order['course_id'];

        // 有效权益（购买/兑换/分销开通）：一律禁止再次支付
        $hasBenefit = (new UserCourseBenefit())->where('uid', $uid)
            ->where('course_id', $courseId)
            ->where('status', UserCourseBenefit::STATUS_VALID)
            ->whereNull('del_time')
            ->count();
        if ($hasBenefit) {
            return res()->fail('您已购买该课程，请勿重复购买', CourseErrorCode::DUPLICATE_PURCHASE);
        }

        // 同课程其他已支付订单（权益被回收/异常缺失时兜底，避免二次扣款）
        $paidOther = (new CourseOrder())->where('uid', $uid)
            ->where('course_id', $courseId)
            ->where('status', CourseOrder::STATUS_PAID)
            ->where('order_sn', '<>', $order['order_sn'])
            ->whereNull('del_time')
            ->count();
        if ($paidOther) {
            return res()->fail('您已购买该课程，请勿重复购买', CourseErrorCode::DUPLICATE_PURCHASE);
        }

        return null;
    }

    /**
     * 权益是否由本订单开通（用于回调重试的幂等判定）
     */
    private function isBenefitOpenedByOrder($benefit, string $orderSn): bool
    {
        return (string)($benefit['source'] ?? '') === UserCourseBenefit::SOURCE_BUY
            && (string)($benefit['source_sn'] ?? '') === $orderSn;
    }

    /**
     * 重复购买处理：
     *  - 内部支付：返回失败 → 外层支付事务回滚（资金不扣、订单不变、权益不重复开通）；
     *  - 外部支付：资金已到账，标记订单已支付 + 支付流水打标 + 告警日志，转人工退款。
     */
    private function handleDuplicatePurchase($order, $benefit, string $orderSn, $payment, $checkResult = null): CHttpResponse
    {
        $uid = (int)$order['uid'];
        $courseId = (int)$order['course_id'];
        // 传入支付层结论（checkResult[].status），避免二次判断与支付核心分歧
        $isOutPay = $this->isOutsidePayment($payment, $checkResult);

        setErrLog(sprintf(
            '[ALERT][DUPLICATE_COURSE_PURCHASE] uid=%s course_id=%s order_sn=%s 已存在有效权益(source=%s source_sn=%s) 支付类型=%s 金额=%s',
            $uid,
            $courseId,
            $orderSn,
            (string)($benefit['source'] ?? ''),
            (string)($benefit['source_sn'] ?? ''),
            $isOutPay ? '外部支付' : '内部支付',
            (string)$order['pay_amount']
        ));

        if (!$isOutPay) {
            // 内部支付（余额/积分）：拒绝 → 外层捕获后回滚本次支付事务
            return res()->fail('您已购买该课程，请勿重复支付', CourseErrorCode::DUPLICATE_PURCHASE);
        }

        // 外部支付：资金已到账，不能因重复购买导致"钱收了而订单无状态"，标记已支付并转人工退款
        $now = msectime();
        $order->save([
            'status'      => CourseOrder::STATUS_PAID,
            'pay_time'    => $now,
            'update_time' => $now,
        ]);
        try {
            // 支付流水打标，便于运营检索"重复购买待退款"记录
            Db::name('pay_record')->where('from_id', $orderSn)
                ->where('from_table', 'course_order')
                ->update([
                    'payment_info' => Db::raw("JSON_SET(IFNULL(payment_info, '{}'), '$.duplicate_course_purchase', 1)"),
                ]);
        } catch (\Throwable $e) {
            setErrLog(sprintf('[ALERT][DUPLICATE_COURSE_PURCHASE] 支付流水打标失败 order_sn=%s', $orderSn), $e);
        }

        return res()->success();
    }

    /**
     * 是否外部支付（微信/支付宝等渠道）。
     *
     * 判定顺序：
     *  1) 优先采用支付层结论（PayBusiness::success / PaymentService::checkPay 约定：0=外部渠道、1=平台币种），
     *     组合支付中只要含任一外部支付腿，资金即已进入渠道，必须按外部处理；
     *  2) 回退按支付方式是否属于 outside_coin 配置判定；
     *  3) 配置异常时按平台币种处理（走可回滚路径，不会造成不可逆扣款）。
     */
    private function isOutsidePayment($payment, $checkResult = null): bool
    {
        if (is_array($checkResult) && !empty($checkResult)) {
            foreach ($checkResult as $leg) {
                if (isset($leg['status']) && (int)$leg['status'] === 0) {
                    return true;
                }
            }
            return false;
        }

        $coinId = (is_array($payment) && isset($payment[0][0])) ? $payment[0][0] : null;
        try {
            $outCoins = arrConfig()->getParam('outside_coin');
            if ($coinId !== null) {
                return array_key_exists($coinId, (array)$outCoins);
            }
        } catch (\Throwable $e) {
            // 配置异常：按平台币种处理（可回滚，方向安全）
        }
        return false;
    }
}
