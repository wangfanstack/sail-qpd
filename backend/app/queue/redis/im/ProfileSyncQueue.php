<?php

namespace app\queue\redis\im;

use app\api\service\ImService;
use support\Log;
use Webman\RedisQueue\Consumer;

/**
 * +---------------------------
 * | Class ProfileSyncQueue
 * | IM（HiChat）用户资料变更实时同步队列
 * +---------------------------
 * 消费同一 im-profile-queue 上的两类消息：
 *   1. 注册成功后由 RegisterService::put 投递（user_id+nickname+version），
 *      经 upsert 在 HiChat 自动创建 IM 用户档案（返回 is_new=true）；
 *   2. 用户在 app/api/service/UsersService::userEdit 编辑资料后投递的增量变更消息。
 * 两类消息均调用 ImService::syncUserProfile 同步至 HiChat。
 *
 * 重试策略：
 *  - syncUserProfile 仅在可重试错误（10006/10007/网络异常）时抛出异常，
 *    抛出后由 redis-queue 按 retry_seconds 退避自动重试（max_attempts 上限）；
 *  - 不可重试错误（用户禁用/鉴权失败/商户未开通等）在 service 内记录日志后静默返回，不触发重试。
 * +---------------------------
 */
class ProfileSyncQueue implements Consumer
{
    // 要消费的队列名（与 UsersService 派发端严格一致）
    public $queue = 'im-profile-queue';

    // 连接名，对应 plugin/webman/redis-queue/redis.php 里的连接
    public $connection = 'default';

    // 消费
    public function consume($data)
    {
        $userId = $data['user_id'] ?? '';
        if (empty($userId)) {
            // 坏消息：缺少必要参数，记录后丢弃，避免阻塞队列
            Log::warning('IM资料同步队列消息缺少 user_id，丢弃', ['data' => $data]);
            return;
        }

        try {
            (new ImService())->syncUserProfile($data);
        } catch (\Exception $e) {
            // 可重试错误：原样抛出，交由 redis-queue 退避重试
            Log::warning('IM资料同步失败，等待队列重试', [
                'user_id' => $userId,
                'code'    => $e->getCode(),
                'error'   => $e->getMessage(),
            ]);
            throw $e;
        } catch (\Throwable $e) {
            // 未知致命错误（如代码异常）：兜底记录后丢弃，避免坏消息无限重试
            Log::error('IM资料同步发生未知异常，丢弃消息', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);
        }
    }
}
