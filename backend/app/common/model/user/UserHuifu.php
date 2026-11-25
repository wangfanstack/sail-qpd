<?php
/**
 * 用户汇付账户（实名 / 开户 / 入驻状态）
 *
 * 表结构见 sql/add_withdraw_huifu.sql
 */

namespace app\common\model\user;

use app\common\model\BaseModel;

class UserHuifu extends BaseModel
{
    protected $table = 'user_huifu';

    /** 可用（开户 + 入驻均通过） */
    public const STATUS_AVAILABLE = 4;

    /** 冻结（汇付侧限制，不可提现） */
    public const STATUS_FROZEN = 6;

    /**
     * 是否可发起提现（状态可用 + 有汇付户号）
     */
    public static function canWithdraw(array $row): bool
    {
        return (int)($row['status'] ?? 0) === self::STATUS_AVAILABLE
            && (string)($row['huifu_id'] ?? '') !== '';
    }
}
