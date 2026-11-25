<?php
/**
 * 支付主动查单兜底服务
 *
 * 背景：三方支付的入账依赖异步通知（notify_url）。若通知因网络抖动、网关未回调、
 * 部署切换（URL 未生效）等原因丢失或超时，本地支付记录会一直停留在「待支付」，
 * 最终被超时关闭任务置为「已关闭」，出现「用户已付款、订单却关闭」的资损与客诉。
 *
 * 兜底方案：在订单有效期内按退避策略主动调用支付平台查单接口确认结果并幂等落地。
 * - 触发方式一：定时任务（system_settlement code=pay_query_sync，每 30 秒一轮，见 sql/add_pay_query_sync_task.sql）
 * - 触发方式二：客户端查单接口 /api/pay/status（用户停留在收银台/结果页时近实时补单）
 * - 触发方式三：php webman pay:query-sync（手动/独立进程调度）
 *
 * 查询频率与重试（config/pay.php → query_sync）：
 * - 支付发起后 min_age 秒内不查（用户可能还在收银台）；
 * - 超出「订单有效期（sysConfig shop.cancel_time）+ grace」后不再查询，交给超时关闭任务；
 * - 单条记录最多 max_attempts 次，按 backoff 退避表递增间隔，超出表长后固定取最后一项；
 * - 退避计数存放 Redis（key 带 TTL），Redis 不可用时降级为「不限流」，不影响兜底可用性。
 *
 * 幂等与避免重复更新：
 * - 查询落地统一经 PayBusinessLock::business(from_id) 与异步通知串行化；
 * - 落地侧（AlipayPay::settle）在锁内重新查库并校验 status 必须为待支付，
 *   重复调用/已被通知入账的记录直接跳过，不重复触发订单状态与奖金链路；
 * - 业务成功/取消复用 PayBusiness::success()/cancel()，与通知路径完全一致。
 *
 * @see \app\common\service\pay\storage\AlipayPay::sync()
 * @see \app\common\service\pay\PayBusiness::syncOrderInfo()
 */

namespace app\common\service\pay;

use app\common\exceptions\LockException;
use app\common\lock\PayBusinessLock;
use app\common\model\pay\PayRecord;
use support\Container;
use support\Log;
use support\Redis;
use think\facade\Db;

class PayQuerySyncService
{
    /** Redis 键前缀：下次允许查询时间（毫秒时间戳） */
    const KEY_NEXT = 'pay:querysync:next:';
    /** Redis 键前缀：已查询次数 */
    const KEY_CNT = 'pay:querysync:cnt:';
    /** Redis 键 TTL（秒）：覆盖订单有效期内的重试窗口 */
    const KEY_TTL = 86400;

    /**
     * 配置（config/pay.php → query_sync）
     */
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config ?: (array)config('pay.query_sync', []);
    }

    /**
     * 扫描待支付记录并主动查单落地（定时任务/CLI 入口）
     *
     * @return array 统计信息
     */
    public function syncPendingRecords(): array
    {
        $stat = [
            'scanned' => 0, 'queried' => 0, 'success' => 0, 'closed' => 0, 'pending' => 0,
            'not_exist' => 0, 'amount_mismatch' => 0, 'query_failed' => 0, 'failed' => 0, 'skipped' => 0,
        ];

        $channels = array_values(array_filter(array_map('strval', (array)$this->channels())));
        if (empty($channels)) {
            return $stat;
        }

        $nowMs = msectime();
        $minAgeMs = max(0, $this->minAgeSeconds()) * 1000;
        $maxAgeMs = max(1, $this->maxAgeSeconds()) * 1000;

        $records = (new PayRecord())
            ->where('status', PayBusiness::TRADE_ING)
            ->whereIn('channel', $channels)
            // 凭据类线下支付（103/104/106/107）不走三方查单：其识别码由系统生成，
            // 用户线下转账后上传凭据由后台人工审核，主动查单既无意义也会白耗接口配额
            ->whereNotIn('payment', PayBusiness::OFFLINE_PAYMENTS)
            ->where('paycode', '<>', '')
            ->where('create_time', '<=', $nowMs - $minAgeMs)
            ->where('create_time', '>=', $nowMs - $maxAgeMs)
            ->order('create_time', 'asc')
            ->limit($this->batch())
            ->select();

        foreach ($records as $record) {
            /** @var PayRecord $record */
            $stat['scanned']++;
            $result = $this->queryRecord($record);
            // 未真正发起远程查询（限流/未到间隔/锁占用）：仅计入 skipped
            if (in_array($result, ['skipped', 'lock_busy'], true)) {
                $stat['skipped']++;
                continue;
            }
            $stat['queried']++;
            if ($result === 'skip') {
                // 查询已发起，但记录已被并发流程处理（通知已入账等），无需重复落地
                $stat['skipped']++;
                continue;
            }
            if (array_key_exists($result, $stat) && !in_array($result, ['scanned', 'queried'], true)) {
                $stat[$result]++;
            } else {
                $stat['failed']++;
            }
        }

        return $stat;
    }

    /**
     * 按支付码触发一次主动查单（前台 /api/pay/status、后台手动同步查单使用）
     *
     * @param string $paycode 支付记录关键码（三方订单号）
     * @param int $uid 当前登录用户ID（>0 时校验支付记录归属业务订单，防越权触发）
     * @param bool $force 是否跳过退避/有效期限制（管理员手动查单为 true：显式操作应立即执行；
     *                    仍保留业务锁与落地侧幂等校验，不会重复入账）
     * @return array{triggered:bool, result:string}
     */
    public function syncByPaycode(string $paycode, int $uid = 0, bool $force = false): array
    {
        if ($paycode === '') {
            return ['triggered' => false, 'result' => 'empty_paycode'];
        }

        $record = (new PayRecord())->where('paycode', $paycode)->find();
        if (empty($record) || empty($record->id)) {
            return ['triggered' => false, 'result' => 'not_found'];
        }

        if ((int)$record['status'] !== PayBusiness::TRADE_ING) {
            // 已支付/已关闭/审核中等终态：无需查单
            return ['triggered' => false, 'result' => 'not_pending'];
        }

        if (in_array((int)$record['payment'], PayBusiness::OFFLINE_PAYMENTS, true)) {
            return ['triggered' => false, 'result' => 'offline_payment'];
        }

        $channels = array_filter(array_map('strval', (array)$this->channels()));
        if (!in_array((string)$record['channel'], $channels, true)) {
            return ['triggered' => false, 'result' => 'channel_not_supported'];
        }

        if ($uid > 0 && $this->resolveOwnerUid($record) !== $uid) {
            Log::warning('支付查单兜底：归属校验失败，拒绝触发', [
                'paycode' => $paycode,
                'uid' => $uid,
            ]);
            return ['triggered' => false, 'result' => 'forbidden'];
        }

        if (!$force && !$this->allowQuery($paycode, (int)$record['create_time'])) {
            return ['triggered' => false, 'result' => 'throttled'];
        }

        return ['triggered' => true, 'result' => $this->queryRecord($record, $force)];
    }

    /**
     * 对单条记录执行一次主动查单（加锁 + 结果落地），返回落地结果
     *
     * 返回值语义：
     * - skipped   未发起查询（未到最小间隔/超出次数上限/超出有效期窗口）
     * - lock_busy 业务单正在被其它流程处理，本轮未查询
     * - 其余为落地结果（success/closed/pending/not_exist/amount_mismatch/query_failed/failed/skip）
     *
     * @param PayRecord $record
     * @param bool $force 是否跳过退避/有效期限制（管理员手动查单）
     * @return string
     */
    protected function queryRecord(PayRecord $record, bool $force = false): string
    {
        $paycode = (string)$record['paycode'];

        if (!$force && !$this->allowQuery($paycode, (int)$record['create_time'])) {
            return 'skipped';
        }

        // 先记一次尝试：即使本次查询/落地异常，也不会退化成无限重试
        $this->markAttempt($paycode);

        $channel = (string)$record['channel'];
        /** @var PayService $payService */
        $payService = Container::get(PayService::class);

        $result = 'failed';
        try {
            $instance = $payService->getPayInstance($channel);
            // 与异步通知同锁：同一业务单的「通知 + 查单」串行化，避免并发重复入账
            PayBusinessLock::business((string)$record['from_id'], function () use ($instance, $paycode, &$result) {
                $res = $instance->sync($paycode);
                $result = (string)($res['settled'] ?? 'pending');
            });
        } catch (LockException $e) {
            // 业务单正在被其它流程处理（通知/退款/本次另一轮扫描）：本轮未查询，下轮再查
            Log::info('支付查单兜底：业务单处理中，本轮跳过', ['paycode' => $paycode, 'channel' => $channel]);
            $result = 'lock_busy';
        } catch (\Throwable $e) {
            Log::warning('支付查单兜底：查询异常', [
                'paycode' => $paycode,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
            $result = 'failed';
        }

        // 终态清理退避状态：成功/已关闭/记录已非待支付（skip）都不再需要后续轮询
        if (in_array($result, ['success', 'closed', 'skip'], true)) {
            $this->clearAttempt($paycode);
        }

        return $result;
    }

    /**
     * 是否允许本轮查询（次数上限 + 最小间隔 + 有效期窗口）
     */
    protected function allowQuery(string $paycode, int $createTimeMs): bool
    {
        $nowMs = msectime();
        $minAgeMs = $this->minAgeSeconds() * 1000;
        if ($createTimeMs > 0 && $nowMs - $createTimeMs < $minAgeMs) {
            return false;
        }
        if ($createTimeMs > 0 && $nowMs - $createTimeMs > $this->maxAgeSeconds() * 1000) {
            return false;
        }

        try {
            $cnt = (int)Redis::get(self::KEY_CNT . $paycode);
            if ($cnt >= $this->maxAttempts()) {
                return false;
            }
            $next = (int)Redis::get(self::KEY_NEXT . $paycode);

            return $next <= 0 || $nowMs >= $next;
        } catch (\Throwable $e) {
            // Redis 不可用：降级为不限流（查单本身幂等，最坏只是多查几次）
            Log::warning('支付查单兜底：退避状态读取失败，降级放行', [
                'paycode' => $paycode,
                'error' => $e->getMessage(),
            ]);
            return true;
        }
    }

    /**
     * 记录一次查询尝试并写入下次可查询时间（指数退避）
     */
    protected function markAttempt(string $paycode): void
    {
        try {
            $cnt = (int)Redis::incr(self::KEY_CNT . $paycode);
            Redis::expire(self::KEY_CNT . $paycode, self::KEY_TTL);

            $nextMs = msectime() + $this->backoffSeconds($cnt) * 1000;
            Redis::set(self::KEY_NEXT . $paycode, (string)$nextMs);
            Redis::expire(self::KEY_NEXT . $paycode, self::KEY_TTL);
        } catch (\Throwable $e) {
            Log::warning('支付查单兜底：退避状态写入失败', [
                'paycode' => $paycode,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 清理退避状态（记录进入终态后调用）
     */
    protected function clearAttempt(string $paycode): void
    {
        try {
            Redis::del(self::KEY_CNT . $paycode);
            Redis::del(self::KEY_NEXT . $paycode);
        } catch (\Throwable $e) {
            // 忽略：TTL 会自动清理
        }
    }

    /**
     * 第 N 次查询后应等待的秒数（退避表；超出表长固定取最后一项）
     */
    protected function backoffSeconds(int $attempt): int
    {
        $table = (array)($this->config['backoff'] ?? []);
        if (empty($table)) {
            $table = [10, 20, 30, 60, 120, 300];
        }
        $table = array_values(array_map('intval', $table));
        $idx = max(0, min(count($table) - 1, $attempt - 1));

        return max(1, $table[$idx]);
    }

    /**
     * 提交查询的最长时长（秒）：订单有效期 + 宽限，有效期取商城订单倒计时（与超时关闭任务同口径）
     */
    protected function maxAgeSeconds(): int
    {
        $window = (int)($this->config['window'] ?? 0);
        if ($window > 0) {
            return $window;
        }
        $cancelMinutes = (int)sysConfig('shop', 'cancel_time');
        $cancelMinutes = $cancelMinutes > 0 ? $cancelMinutes : 30;

        return $cancelMinutes * 60 + max(0, (int)($this->config['grace'] ?? 300));
    }

    /**
     * 解析支付记录归属业务订单的用户ID（0 = 无法解析）
     *
     * 前台触发查单前用于归属校验：解析失败时视为无权限，避免凭 paycode 越权触发入账。
     *
     * @param PayRecord $record 支付记录模型（与 queryRecord 一致，勿传数组）
     */
    protected function resolveOwnerUid(PayRecord $record): int
    {
        $fromTable = (string)($record['from_table'] ?? '');
        $fromId = (string)($record['from_id'] ?? '');
        if ($fromTable === '' || $fromId === '') {
            return 0;
        }

        try {
            if ($fromTable === 'mall_order') {
                // 商品订单的 from_id 可能是子订单号或合单号
                $uid = Db::name($fromTable)->where(function ($query) use ($fromId) {
                    $query->where('order_sn', $fromId)->whereOr('merge_order_no', $fromId);
                })->whereNull('del_time')->value('uid');
            } else {
                $uid = Db::name($fromTable)->where('order_sn', $fromId)->whereNull('del_time')->value('uid');
            }
        } catch (\Throwable $e) {
            Log::warning('支付查单兜底：订单归属解析失败', [
                'from_table' => $fromTable,
                'from_id' => $fromId,
                'error' => $e->getMessage(),
            ]);
            return 0;
        }

        return (int)$uid;
    }

    protected function channels(): array
    {
        $channels = $this->config['channels'] ?? ['alipayPay'];

        return is_array($channels) ? $channels : [$channels];
    }

    protected function minAgeSeconds(): int
    {
        return max(0, (int)($this->config['min_age'] ?? 5));
    }

    protected function maxAttempts(): int
    {
        return max(1, (int)($this->config['max_attempts'] ?? 20));
    }

    protected function batch(): int
    {
        return max(1, (int)($this->config['batch'] ?? 50));
    }
}
