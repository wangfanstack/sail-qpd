<?php
/**
 * 汇付提现打款队列消费者
 *
 * 队列名必须与投递端完全一致：QueueService 会拼 {prefix}-queue，
 * 因此投递时用 'huifu_withdraw-queue'（方案 §5.6 / §7.9）。
 *
 * 约束（决策 D-04）：
 *   - 与 dayRelease/dayWage/express 等任务共用 redis_consumer_fast 进程，
 *     单 job 硬时限 15s（在 HuifuWithdrawService::handle 内控制）；
 *   - 不依赖框架自动重试：异常一律在 service 内消化，由定时任务按状态收敛。
 */

namespace app\queue\redis\fast;

use app\common\service\finance\HuifuWithdrawService;
use support\Redis;
use Webman\RedisQueue\Consumer;
use support\Log;

class HuifuWithdraw implements Consumer
{
    /** 要消费的队列名 */
    public $queue = 'huifu_withdraw-queue';

    /** 连接名，对应 config/plugin/webman/redis-queue/redis.php */
    public $connection = 'default';

    /** 全局暂停键：资损止血时置位，job 直接丢弃并告警 */
    public const PAUSE_KEY = 'huifu:withdraw:pause';

    public function consume($data)
    {
        if (Redis::get(self::PAUSE_KEY)) {
            Log::warning('汇付提现任务已暂停，丢弃队列消息', ['data' => $data]);
            return;
        }

        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            Log::error('汇付提现队列消息非法', ['data' => $data]);
            return;
        }

        (new HuifuWithdrawService())->handle($id);
    }
}
