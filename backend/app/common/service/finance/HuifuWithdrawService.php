<?php
/**
 * 汇付提现编排（状态机 + 两段式打款 + 失败分流）
 *
 * 状态机（方案 §7.8）：0待打款 1转账中 2转账成功(待取现) 3转账失败(已退回)
 *                    4取现中 5取现成功 6取现失败(待回冲) 7待人工 8待重发
 *
 * 硬约束：
 *   - 状态迁移只允许走 transit()（CAS），禁止任何地方直写 remit_status / active；
 *   - 余额支付与取现都是「先落状态再调接口」，HTTP 永不进事务；
 *   - 可恢复失败（余额不足等）转 8 待重发，**不退款**；用户侧不可恢复才退款；
 *   - 单笔处理硬时限 15s（与 fast 队列其他任务共存，决策 D-04）。
 */

namespace app\common\service\finance;

use app\common\service\huifu\HuifuErrorMapper;
use app\common\service\huifu\HuifuPayoutResult;
use app\common\service\huifu\HuifuPayoutService;
use app\common\service\huifu\PayoutIntent;
use think\facade\Db;
use support\Log;
use support\Redis;

class HuifuWithdrawService
{
    public const ST_PENDING   = 0;  // 待打款
    public const ST_PAYING    = 1;  // 转账中
    public const ST_PAID      = 2;  // 转账成功（待取现）
    public const ST_PAY_FAIL  = 3;  // 转账失败（已退回）
    public const ST_CASHING   = 4;  // 取现中
    public const ST_SUCCESS   = 5;  // 取现成功
    public const ST_CASH_FAIL = 6;  // 取现失败（待回冲）
    public const ST_MANUAL    = 7;  // 待人工
    public const ST_RESEND    = 8;  // 待重发

    /** 迁移白名单：目标态 => 允许的来源态 */
    private const ALLOWED = [
        self::ST_PAYING   => [self::ST_PENDING, self::ST_RESEND],
        self::ST_PAID     => [self::ST_PAYING],
        // 失败已退回：0 待打款 / 8 待重发 都还没真正出款（钱已从余额扣、汇付未受理），
        // 人工完结「未打款」时必须允许从这里退回，否则待打款单永远退不了款
        self::ST_PAY_FAIL => [self::ST_PENDING, self::ST_PAYING, self::ST_CASH_FAIL, self::ST_MANUAL, self::ST_RESEND],
        self::ST_CASHING  => [self::ST_PAID],
        // 已到账：0 待打款（线下已打款）、8 待重发（补足后线下打款）同样需要允许人工确认
        self::ST_SUCCESS  => [self::ST_PENDING, self::ST_CASHING, self::ST_MANUAL, self::ST_RESEND],
        self::ST_CASH_FAIL => [self::ST_CASHING],
        self::ST_MANUAL   => [self::ST_PAYING, self::ST_PAID, self::ST_CASHING, self::ST_CASH_FAIL],
        self::ST_RESEND   => [self::ST_PAYING, self::ST_CASHING],
    ];

    private HuifuPayoutService $payout;

    public function __construct()
    {
        $this->payout = new HuifuPayoutService();
    }

    // ============================================================
    //  状态迁移（唯一入口）
    // ============================================================
    public function transit(int $id, int $to, array $extra = []): bool
    {
        $from = self::ALLOWED[$to] ?? [];
        if ($from === []) {
            throw new \InvalidArgumentException("非法目标状态 {$to}");
        }
        $affected = Db::table('finance_withdraw')
            ->where('id', $id)
            ->whereIn('remit_status', $from)
            ->update(array_merge($extra, [
                'remit_status' => $to,
                'update_time'  => msectime(),
            ]));
        if ((int)$affected !== 1) {
            Log::info('提现状态迁移跳过（已被并发推进）', ['id' => $id, 'to' => $to]);
            return false;
        }
        return true;
    }

    // ============================================================
    //  队列入口
    // ============================================================
    public function handle(int $id): void
    {
        $deadline = microtime(true) + 15;

        $lockKey = "huifu:wd:{$id}";
        if (!Redis::setnx($lockKey, '1')) {
            return; // 已有任务在处理，交给定时任务兜底
        }
        Redis::expire($lockKey, 120);

        try {
            $row = $this->row($id);
            if (!$row || (string)$row['channel'] !== 'huifu') {
                return;
            }
            $status = (int)$row['remit_status'];
            if (!in_array($status, [self::ST_PENDING, self::ST_PAYING, self::ST_PAID, self::ST_RESEND], true)) {
                return; // 其余态由查单/通知推进
            }
            // 超出自动审核限额的单必须等后台审核：审核通过时会先清 audit_required 再投递，
            // 任何未清标记的路径（定时补投、后台查单）都不得进入打款
            if ((int)($row['audit_required'] ?? 0) === 1) {
                Log::info('待人工审核，跳过自动打款', ['id' => $id]);
                return;
            }

            // 0 待打款：先落意图（1 转账中），生成当次流水
            if ($status === self::ST_PENDING) {
                if (!$this->transit($id, self::ST_PAYING, [
                    'pay_req_seq_id' => $this->seq($row['order_sn'], 'P', (int)$row['retry_times']),
                ])) {
                    return;
                }
                $row = $this->row($id) ?: $row;
                $status = self::ST_PAYING;
            }

            // 8 待重发：仅后台手动重发会走到这里（队列本身不会自动重发 8）
            if ($status === self::ST_RESEND) {
                if (!$this->transit($id, self::ST_PAYING, [
                    'pay_req_seq_id' => $this->seq($row['order_sn'], 'P', (int)$row['retry_times']),
                    'remit_msg'      => '后台手动重发',
                ])) {
                    return;
                }
                $row = $this->row($id) ?: $row;
                $status = self::ST_PAYING;
            }

            // ① 余额支付（1 → 2）
            if ($status === self::ST_PAYING) {
                $res = $this->payout->acctPay($this->intent($row), (int)$row['retry_times']);

                if ($res->isFailed()) {
                    $this->onPayFailed($id, $res);
                    return;
                }
                if (!$res->isBusinessSuccess()) {
                    return; // 处理中/未知 → 等查单
                }
                $this->transit($id, self::ST_PAID, ['pay_hf_seq_id' => $res->hfSeqId()]);
            }

            // ② 取现（2 → 4），剩余时间不足 4s 则留给定时任务
            if (microtime(true) > $deadline - 4) {
                return;
            }
            if (!$this->transit($id, self::ST_CASHING, [
                'cash_req_seq_id' => $this->seq($row['order_sn'], 'C', (int)$row['retry_times']),
            ])) {
                return;
            }
            $row = $this->row($id) ?: $row;
            $res = $this->payout->encashment($this->intent($row), (int)$row['retry_times']);

            if ($res->isFailed()) {
                $this->onCashFailed($id, $res, $row);
            }
            // 处理中（官方成功示例即 P）/未知：停留 4，等通知或查单
        } catch (\Throwable $e) {
            Log::error('汇付提现处理异常', ['id' => $id, 'error' => $e->getMessage()]);
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => mb_substr($e->getMessage(), 0, 250)]);
        } finally {
            Redis::del($lockKey);
        }
    }

    // ============================================================
    //  失败分流
    // ============================================================
    protected function onPayFailed(int $id, HuifuPayoutResult $res): void
    {
        $class = HuifuErrorMapper::classify($res->code(), $res->msg(), 'pay');
        $hint = HuifuErrorMapper::adminHint($class, $res->code(), $res->msg());

        switch ($class) {
            case HuifuErrorMapper::CLASS_FATAL:
                $this->refundBalance($id, $hint);
                break;
            case HuifuErrorMapper::CLASS_DUPLICATE:
            case HuifuErrorMapper::CLASS_UNCERTAIN:
                // 已受理或结果未定：保持 1，等查单；绝不能退款
                Log::warning('余额支付结果未定', ['id' => $id, 'hint' => $hint]);
                break;
            case HuifuErrorMapper::CLASS_CONFIG:
                $this->transit($id, self::ST_MANUAL, ['remit_msg' => $hint]);
                break;
            default: // RECOVERABLE
                $this->transit($id, self::ST_RESEND, ['remit_msg' => $hint]);
                break;
        }
    }

    protected function onCashFailed(int $id, HuifuPayoutResult $res, array $row): void
    {
        $class = HuifuErrorMapper::classify($res->code(), $res->msg(), 'cash');
        $hint = HuifuErrorMapper::adminHint($class, $res->code(), $res->msg());

        switch ($class) {
            case HuifuErrorMapper::CLASS_FATAL:
                // 用户侧问题：先回冲（用户户 → 平台户），再退平台余额
                $this->transit($id, self::ST_CASH_FAIL, ['remit_msg' => $hint]);
                $back = $this->payout->refundBack($this->intent($row), (int)$row['retry_times']);
                if ($back->isBusinessSuccess()) {
                    $this->refundBalance($id, '取现失败已回冲：' . $hint);
                } else {
                    $this->transit($id, self::ST_MANUAL, ['remit_msg' => '回冲未成功：' . $hint]);
                }
                break;
            case HuifuErrorMapper::CLASS_DUPLICATE:
            case HuifuErrorMapper::CLASS_UNCERTAIN:
                Log::warning('取现结果未定', ['id' => $id, 'hint' => $hint]);
                break;
            case HuifuErrorMapper::CLASS_CONFIG:
                $this->transit($id, self::ST_MANUAL, ['remit_msg' => $hint]);
                break;
            default: // RECOVERABLE（含用户户余额不足）→ 待重发，不回冲不退款
                $this->transit($id, self::ST_RESEND, ['remit_msg' => $hint]);
                break;
        }
    }

    /** 退回平台余额（与状态迁移同事务） */
    public function refundBalance(int $id, string $msg): bool
    {
        $row = $this->row($id);
        if (!$row) {
            return false;
        }
        try {
            Db::transaction(function () use ($id, $row, $msg) {
                account($row['uid'])->typeCode('withdrawCancel')->coinId($row['coin_type'])
                    ->fromId($id)->about('提现失败退回入账')->send($row['amount']);
                $ok = $this->transit($id, self::ST_PAY_FAIL, [
                    'active'     => 2,
                    'end_time'   => msectime(),
                    'remit_msg'  => mb_substr($msg, 0, 250),
                ]);
                if (!$ok) {
                    throw new \RuntimeException('状态迁移失败，事务回滚');
                }
            });
            return true;
        } catch (\Throwable $e) {
            Log::error('提现退回余额失败', ['id' => $id, 'error' => $e->getMessage()]);
            return false;
        }
    }

    // ============================================================
    //  定时收敛（1/2/4）
    // ============================================================
    /**
     * @return array 统计
     */
    public function poll(int $limit = 200): array
    {
        $stat = ['scan' => 0, 'requeued' => 0, 'paid' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0];
        $rows = Db::table('finance_withdraw')
            ->where('channel', 'huifu')
            // 0 也纳入扫描：受理后投递失败/消费者未启动时，靠这里补投，避免永久停留
            ->whereIn('remit_status', [self::ST_PENDING, self::ST_PAYING, self::ST_PAID, self::ST_CASHING])
            // 转人工审核的单（超自动审核限额）必须等后台审核，不能被定时任务补投
            ->where('audit_required', 0)
            ->where('post_time', '<', msectime() - 60000)
            ->orderBy('post_time')
            ->limit($limit)
            ->get()
            ->toArray();

        foreach ($rows as $row) {
            $stat['scan']++;
            $row = (array)$row;
            $id = (int)$row['id'];
            $status = (int)$row['remit_status'];

            // 0 待打款：补投（队列消息丢失/投递失败）
            if ($status === self::ST_PENDING) {
                $this->handle($id);
                $stat['requeued']++;
                continue;
            }

            if ($status === self::ST_CASHING) {
                $this->pollCash($id, $row, $stat);
                continue;
            }

            // 1 转账中 / 2 待取现：都先查余额支付
            if ($status === self::ST_PAYING) {
                $res = $this->payout->queryPay($this->payQuery($row));
                if ($res->isFailed()) {
                    $stat['skipped']++;
                    continue; // 查单本身失败：不改状态
                }
                $stat = $this->applyPayStat($id, $row, $res, $stat);
            }

            // 2 待取现：推进取现（handle 内部自带锁与幂等判断）
            $latest = $this->row($id);
            if ($latest !== null && (int)$latest['remit_status'] === self::ST_PAID) {
                $this->handle($id);
                $stat['paid']++;
            }
        }
        return $stat;
    }

    protected function pollCash(int $id, array $row, array &$stat): void
    {
        $res = $this->payout->queryCash($this->cashQuery($row));
        if ($res->isFailed()) {
            $stat['skipped']++;
            return;
        }
        $data = $res->data();
        $statVal = $res->transStat();

        // 三项校验：流水匹配 / 金额 / 手续费（§7.4.4 ③）
        if (!$this->cashQueryMatched($row, $data)) {
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => '查单校验不通过：流水或金额不一致']);
            $stat['failed']++;
            return;
        }

        if ($statVal === 'S') {
            $this->transit($id, self::ST_SUCCESS, [
                'active'    => 1,
                'cash_hf_seq_id' => (string)($data['org_hf_seq_id'] ?? ''),
                'pass_time' => msectime(),
                'end_time'  => msectime(),
            ]);
            $stat['success']++;
            return;
        }
        if ($statVal === 'P' || $statVal === '') {
            $stat['skipped']++;
            return;
        }

        // F：按 re_exchange 决定能否重试
        $reExchange = (string)($data['re_exchange'] ?? '');
        if ($reExchange === 'Y') {
            $class = HuifuErrorMapper::classify((string)($data['resp_code'] ?? ''), (string)($data['trans_desc'] ?? ''), 'cash');
            if ($class === HuifuErrorMapper::CLASS_FATAL) {
                $this->transit($id, self::ST_CASH_FAIL, ['remit_msg' => (string)($data['trans_desc'] ?? '')]);
                $back = $this->payout->refundBack($this->intent($row), (int)$row['retry_times']);
                if ($back->isBusinessSuccess()) {
                    $this->refundBalance($id, '取现失败已回冲（查单）');
                } else {
                    $this->transit($id, self::ST_MANUAL, ['remit_msg' => '回冲未成功（查单）']);
                }
            } else {
                $this->transit($id, self::ST_RESEND, ['remit_msg' => '取现已退汇，可重发']);
            }
            $stat['failed']++;
            return;
        }

        // 未退汇（re_exchange 为空）：资金位置不确定，转人工，禁止重试
        $this->transit($id, self::ST_MANUAL, ['remit_msg' => '取现失败且未退汇，待人工确认资金位置']);
        $stat['failed']++;
    }

    protected function applyPayStat(int $id, array $row, HuifuPayoutResult $res, array $stat): array
    {
        $statVal = $res->transStat();
        $data = $res->data();

        if ($statVal === 'S') {
            // 三项一致性校验（方案 §7.3.1 ③）：流水、汇付流水、金额，任一不符转人工
            $orgSeq = (string)($data['org_req_seq_id'] ?? '');
            $orgHf  = (string)($data['org_hf_seq_id'] ?? '');
            if ($orgSeq !== '' && (string)$row['pay_req_seq_id'] !== '' && $orgSeq !== (string)$row['pay_req_seq_id']) {
                $this->transit($id, self::ST_MANUAL, ['remit_msg' => '查单流水与本地不一致']);
                $stat['failed']++;
                return $stat;
            }
            if ($orgHf !== '' && (string)$row['pay_hf_seq_id'] !== '' && $orgHf !== (string)$row['pay_hf_seq_id']) {
                $this->transit($id, self::ST_MANUAL, ['remit_msg' => '查单汇付流水与本地不一致']);
                $stat['failed']++;
                return $stat;
            }
            $ordAmt = (string)($data['ord_amt'] ?? '');
            if ($ordAmt !== '' && comp($ordAmt, (string)$row['finish'], 2) !== 0) {
                $this->transit($id, self::ST_MANUAL, ['remit_msg' => '查单金额与本地不一致']);
                $stat['failed']++;
                return $stat;
            }
            $this->transit($id, self::ST_PAID, [
                'pay_hf_seq_id' => $orgHf !== '' ? $orgHf : $res->hfSeqId(),
            ]);
            $stat['paid']++;
            return $stat;
        }
        if ($statVal === 'P' || $statVal === '') {
            $stat['skipped']++;
            return $stat;
        }
        if ($statVal === 'C') {
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => '查单返回完成态（C），本方案不适用']);
            $stat['failed']++;
            return $stat;
        }
        // F
        $class = HuifuErrorMapper::classify((string)($data['resp_code'] ?? ''), (string)($data['trans_desc'] ?? ''), 'pay');
        if ($class === HuifuErrorMapper::CLASS_FATAL) {
            $this->refundBalance($id, '余额支付失败（查单）：' . (string)($data['trans_desc'] ?? ''));
        } elseif ($class === HuifuErrorMapper::CLASS_CONFIG) {
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => '余额支付配置/参数缺陷（查单）']);
        } else {
            $this->transit($id, self::ST_RESEND, ['remit_msg' => '余额支付可恢复失败（查单）']);
        }
        $stat['failed']++;
        return $stat;
    }

    // ============================================================
    //  后台运维操作
    // ============================================================

    /** 主动查单（后台单条同步） */
    public function syncOne(int $id): array
    {
        $row = $this->row($id);
        if (!$row) {
            return ['ok' => false, 'msg' => '单据不存在'];
        }
        $status = (int)$row['remit_status'];

        // 0 待打款：还没发起支付，没有原交易流水（查单必报 21000000 二选一必填）→ 改为补投
        if ($status === self::ST_PENDING) {
            if ((int)($row['audit_required'] ?? 0) === 1) {
                return ['ok' => false, 'msg' => '该单超出自动审核限额，请先在详情页完成审核'];
            }
            $this->handle($id);
            $latest = $this->row($id);
            $moved = $latest !== null && (int)$latest['remit_status'] !== self::ST_PENDING;
            return ['ok' => true, 'msg' => $moved ? '尚未发起支付，已重新提交打款' : '尚未发起支付，已重新提交，请稍后再查'];
        }

        if (in_array($status, [self::ST_PAYING, self::ST_PAID], true)) {
            $res = $this->payout->queryPay($this->payQuery($row));
            if ($res->isFailed()) {
                return ['ok' => false, 'msg' => '查单失败：' . $res->msg()];
            }
            $this->applyPayResult($row, $res->data());

            // 已是「待取现」：查单无法推进，直接补发取现（对应方案 §9.2 的 2 态收敛）
            $latest = $this->row($id);
            if ($latest !== null && (int)$latest['remit_status'] === self::ST_PAID) {
                $this->handle($id);
                $after = $this->row($id);
                $msg = ($after !== null && in_array((int)$after['remit_status'], [self::ST_CASHING, self::ST_SUCCESS], true))
                    ? '已提交取现，请稍后查单确认'
                    : '余额支付已成功，取现待处理';
                return ['ok' => true, 'msg' => $msg];
            }
            return ['ok' => true, 'msg' => '查单完成'];
        }

        if ($status === self::ST_CASHING) {
            $res = $this->payout->queryCash($this->cashQuery($row));
            if ($res->isFailed()) {
                return ['ok' => false, 'msg' => '查单失败：' . $res->msg()];
            }
            if (!$this->cashQueryMatched($row, $res->data())) {
                $this->transit($id, self::ST_MANUAL, ['remit_msg' => '查单校验不通过（流水或金额不一致）']);
                return ['ok' => false, 'msg' => '查单校验不通过，已转人工'];
            }
            $this->applyCashResult($row, $res->data());
            return ['ok' => true, 'msg' => '查单完成'];
        }

        return ['ok' => false, 'msg' => '当前状态无需查单'];
    }

    /** 后台手动重发（仅 8 待重发 / 7 待人工） */
    public function resend(int $id, string $adminName = ''): array
    {
        $row = $this->row($id);
        if (!$row) {
            return ['ok' => false, 'msg' => '单据不存在'];
        }
        $status = (int)$row['remit_status'];
        if (!in_array($status, [self::ST_RESEND, self::ST_MANUAL], true)) {
            return ['ok' => false, 'msg' => '仅「待重发/待人工」可重发'];
        }

        $max = (int)($this->hfConfig()['resendMax'] ?? 5);
        $times = (int)$row['retry_times'];
        if ($times >= $max) {
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => '重发次数已达上限']);
            return ['ok' => false, 'msg' => '重发次数已达上限，已转待人工'];
        }

        Db::table('finance_withdraw')->where('id', $id)->update([
            'retry_times'    => $times + 1,
            'last_retry_time' => msectime(),
            'assessor'       => $adminName,
        ]);
        // 注意：不在这里改状态，由消费者按 8→1（或 7→1）迁移，避免与队列竞争
        try {
            \Webman\RedisQueue\Redis::send('huifu_withdraw-queue', ['v' => 1, 'id' => $id], 0);
        } catch (\Throwable $e) {
            Log::error('提现重发投递失败', ['id' => $id, 'error' => $e->getMessage()]);
            return ['ok' => false, 'msg' => '投递失败，请稍后重试'];
        }
        return ['ok' => true, 'msg' => '已重新投递（第 ' . ($times + 1) . ' 次）'];
    }

    /** 人工完结：paid=确认已到账；failed=确认未打款并退回余额 */
    public function finishManual(int $id, string $result, string $remark, string $adminName = ''): array
    {
        $row = $this->row($id);
        if (!$row) {
            return ['ok' => false, 'msg' => '单据不存在'];
        }
        if ($remark === '') {
            return ['ok' => false, 'msg' => '请填写备注'];
        }
        // 前置校验：终态（已到账/已退回）不可再完结，给出明确提示而不是「状态已变化」
        $finishable = [
            self::ST_PENDING, self::ST_PAYING, self::ST_PAID, self::ST_CASHING,
            self::ST_CASH_FAIL, self::ST_MANUAL, self::ST_RESEND,
        ];
        if (!in_array((int)$row['remit_status'], $finishable, true)) {
            return ['ok' => false, 'msg' => '该单已是终态（已到账/已退回），无需完结'];
        }

        if ($result === 'paid') {
            $ok = $this->transit($id, self::ST_SUCCESS, [
                'active'         => 1,
                'pass_time'      => msectime(),
                'end_time'       => msectime(),
                'assessor'       => $adminName,
                'audit_required' => 0,   // 人工已处理，清掉待审核标记
                'remit_msg'      => mb_substr('人工确认已到账：' . $remark, 0, 250),
            ]);
            return $ok ? ['ok' => true, 'msg' => '已标记完结'] : ['ok' => false, 'msg' => '状态已变化，请刷新'];
        }

        if ($result === 'failed') {
            $ok = $this->refundBalance($id, '人工确认未打款：' . $remark);
            return $ok ? ['ok' => true, 'msg' => '已退回余额'] : ['ok' => false, 'msg' => '退回失败，请查单后再试'];
        }

        return ['ok' => false, 'msg' => '无效的完结结果'];
    }

    // ============================================================
    //  结果落地（通知与查单共用）
    // ============================================================

    /** 余额支付结果（异步通知 / 查单响应 data） */
    /**
     * 余额支付结果决策（纯函数，无副作用，便于单测）
     *
     * @param array $data 同步响应 / 查单响应 / 通知的 data
     * @return array{action:string,reason?:string} action: success|skip|manual|failed
     */
    public function payResultPlan(array $data): array
    {
        $stat = strtoupper((string)($data['trans_stat'] ?? ''));
        if ($stat === 'S') {
            return ['action' => 'success'];
        }
        if ($stat === '' || $stat === 'P') {
            return ['action' => 'skip'];   // 处理中：等下一轮查单
        }
        if ($stat === 'C') {
            return ['action' => 'manual', 'reason' => '完成态(C)：本方案不适用'];
        }
        return ['action' => 'failed'];     // F：交给 onPayFailed 按错误分类分流
    }

    /**
     * 取现结果决策（纯函数，无副作用，便于单测）
     *
     * 关键规则：`re_exchange=Y`（已退汇）才允许回冲或重发；
     * 未退汇（为空/非 Y）说明资金可能卡在渠道 → 一律转人工，不重试不退款。
     *
     * @return array{action:string,reason?:string} action: success|skip|manual|failed
     */
    public function cashResultPlan(array $data): array
    {
        $stat = strtoupper((string)($data['trans_status'] ?? $data['trans_stat'] ?? ''));
        if ($stat === 'S') {
            return ['action' => 'success'];
        }
        if ($stat === '' || $stat === 'P') {
            return ['action' => 'skip'];
        }
        if ((string)($data['re_exchange'] ?? '') !== 'Y') {
            return ['action' => 'manual', 'reason' => '取现失败且未退汇，待人工确认资金位置'];
        }
        return ['action' => 'failed'];     // 已退汇：交给 onCashFailed 按可恢复/不可恢复分流
    }

    /** 余额支付结果落地（异步通知 / 查单响应 data） */
    public function applyPayResult(array $row, array $data): void
    {
        $id = (int)$row['id'];
        $plan = $this->payResultPlan($data);

        if ($plan['action'] === 'success') {
            $this->transit($id, self::ST_PAID, [
                'pay_hf_seq_id' => (string)($data['hf_seq_id'] ?? $data['org_hf_seq_id'] ?? ''),
            ]);
            return;
        }
        if ($plan['action'] === 'skip') {
            return; // 处理中：等下一轮
        }
        if ($plan['action'] === 'manual') {
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => (string)($plan['reason'] ?? '需人工确认')]);
            return;
        }
        $this->onPayFailed($id, HuifuPayoutResult::failed(
            (string)($data['resp_code'] ?? ''),
            (string)($data['trans_desc'] ?? $data['resp_desc'] ?? '')
        ));
    }

    /** 取现结果落地（异步通知 / 查单响应 data） */
    public function applyCashResult(array $row, array $data): void
    {
        $id = (int)$row['id'];
        $plan = $this->cashResultPlan($data);

        if ($plan['action'] === 'success') {
            $this->transit($id, self::ST_SUCCESS, [
                'active'         => 1,
                'cash_hf_seq_id' => (string)($data['hf_seq_id'] ?? $data['org_hf_seq_id'] ?? ''),
                'pass_time'      => msectime(),
                'end_time'       => msectime(),
            ]);
            return;
        }
        if ($plan['action'] === 'skip') {
            return;
        }
        if ($plan['action'] === 'manual') {
            $this->transit($id, self::ST_MANUAL, ['remit_msg' => (string)($plan['reason'] ?? '需人工确认')]);
            return;
        }
        $this->onCashFailed($id, HuifuPayoutResult::failed(
            (string)($data['resp_code'] ?? ''),
            (string)($data['trans_desc'] ?? $data['resp_desc'] ?? '')
        ), $row);
    }

    // ============================================================
    //  辅助
    // ============================================================
    protected function row(int $id): ?array
    {
        $row = Db::table('finance_withdraw')->where('id', $id)->whereNull('del_time')->find();
        return $row ? (array)$row : null;
    }

    protected function intent(array $row): PayoutIntent
    {
        $huifu = Db::table('user_huifu')->where('uid', (int)$row['uid'])->whereNull('del_time')->find();
        $cfg = $this->hfConfig();
        return PayoutIntent::fromRow($row, $huifu ? (array)$huifu : [], $cfg);
    }

    protected function payQuery(array $row): array
    {
        return [
            'org_req_date'   => date('Ymd', (int)($row['post_time'] / 1000)),
            'org_req_seq_id' => (string)($row['pay_req_seq_id'] ?? ''),
            'org_hf_seq_id'  => (string)($row['pay_hf_seq_id'] ?? ''),
            'withdraw_id'    => (int)$row['id'],
            'uid'            => (int)$row['uid'],
        ];
    }

    protected function cashQuery(array $row): array
    {
        $huifu = Db::table('user_huifu')->where('uid', (int)$row['uid'])->whereNull('del_time')->find();
        return [
            'huifu_id'       => (string)($huifu['huifu_id'] ?? ''),
            'org_req_date'   => date('Ymd', (int)($row['post_time'] / 1000)),
            'org_req_seq_id' => (string)($row['cash_req_seq_id'] ?? ''),
            'org_hf_seq_id'  => (string)($row['cash_hf_seq_id'] ?? ''),
            'withdraw_id'    => (int)$row['id'],
            'uid'            => (int)$row['uid'],
        ];
    }

    protected function cashQueryMatched(array $row, array $data): bool
    {
        $orgSeq = (string)($data['org_req_seq_id'] ?? '');
        $orgHf = (string)($data['org_hf_seq_id'] ?? '');
        if ($orgSeq !== '' && (string)$row['cash_req_seq_id'] !== '' && $orgSeq !== (string)$row['cash_req_seq_id']) {
            return false;
        }
        if ($orgHf !== '' && (string)$row['cash_hf_seq_id'] !== '' && $orgHf !== (string)$row['cash_hf_seq_id']) {
            return false;
        }
        $amt = (string)($data['cash_amt'] ?? '');
        if ($amt !== '' && comp($amt, (string)$row['finish']) !== 0) {
            return false;
        }
        // 手续费必须为 0（平台承担）；非 0 只告警，不阻断（否则会误判为查错单）
        if (isset($data['fee_amt']) && comp((string)$data['fee_amt'], '0.00') !== 0) {
            Log::error('取现手续费非0，费率配置可能未生效', ['id' => $row['id'], 'fee_amt' => $data['fee_amt']]);
        }
        return true;
    }

    protected function hfConfig(): array
    {
        $raw = sysConfig('huifu') ?: [];
        $out = [];
        foreach ($raw as $k => $v) {
            $out[str_replace('huifu_', '', (string)$k)] = $v;
        }
        return $out;
    }

    protected function seq(string $orderSn, string $suffix, int $gen = 0): string
    {
        return 'WD' . $orderSn . $suffix . ($gen > 0 ? (string)$gen : '');
    }
}
