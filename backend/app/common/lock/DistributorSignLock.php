<?php

namespace app\common\lock;

use app\common\exceptions\LockException;
use yzh52521\WebmanLock\Locker;

/**
 * 签署链路分布式锁
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §13.2（幂等与并发）
 *
 * 用于「同一用户并发点击发起签署 / 重签」时只产生一条进行中流程。
 *
 * 与 `PayBusinessLock` 的差异：本锁**返回回调的返回值**（需要把 service 的响应
 * 透传给控制器），而 PayBusinessLock 固定返回 true。
 */
class DistributorSignLock extends Locker
{
    /**
     * @param string   $id       锁标识（建议 'sign_' . $uid）
     * @param callable $callback 业务回调，返回值将被透传
     * @return mixed 回调返回值
     * @throws LockException 获取锁失败（有并发请求正在处理）
     */
    public static function business(string $id, callable $callback)
    {
        $lock = self::lock('distributor_sign_' . $id);
        if (!$lock->acquire()) {
            throw new LockException('签署处理中，请稍后重试');
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
