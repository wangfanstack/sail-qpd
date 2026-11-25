<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/7
 * Time: 11:59
 */

namespace app\common\lock;

use app\common\exceptions\LockException;
use yzh52521\WebmanLock\Locker;

class PayBusinessLock extends Locker
{
    /**
     * @param string $id 支付记录id
     * @param callable $callback
     * @return true
     * @throws LockException
     */
    public static function business(string $id, callable $callback)
    {
        $key = 'pay_business_' . $id;
        $lock = self::lock($key);
        if (!$lock->acquire()) {
            throw new LockException('交易处理中，请稍后重试');
        }
        try {
            // 修改用户金额
            $callback();
        } finally {
            $lock->release();
        }
        return true;
    }
}