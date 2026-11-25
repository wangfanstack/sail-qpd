<?php

namespace app\common\service\distributor;

use app\common\model\Users;

/**
 * 资金操作准入门禁（0 元分销员"升级中"拦截）—— 单一判定入口
 *
 * 依据：docs/0元分销员B路径佣金与提现改造方案.md（2026-10-16，D1/D5）
 *
 * 规则（D1 已确认）：**仅拦截"升级中"的 0 元分销员**——
 *   0 元已签协议、已购礼包落位（level_v>=1）但尚未成为正式分销员（is_distributor=0）。
 * 升级中用户**不允许提现、不允许转账**；其余用户（0 元未购礼包、A 清零未注册、
 * 普通注册会员、正式分销员/老板）的提现/转账行为不变。
 *
 * 判据（唯一基线）：
 *   升级中 = `users.is_zero_distributor=1` 且 `users.level_v>=1` 且 `users.is_distributor=0`
 *
 * 接入点：
 *   - 提现申请：`app\api\service\finance\WithdrawService::addWithdraw()`（强拦截，'提现'）
 *   - 转账：`app\api\service\finance\TransferService::transferSend()`（强拦截，'转账'）
 *   - 接口字段：`app\api\service\UsersService::getUsersInfo()` / `DistributorService::getStatus()`
 *     （`can_withdraw` / `withdraw_block_reason`、`can_transfer` / `transfer_block_reason`，供 H5 置灰入口）
 *
 * 说明：`is_zero_distributor=1` 正常蕴含 `is_distributor=0`（注册完成会清零 is_zero）；
 *       显式附加 `is_distributor=0` 用于防御脏数据（is_zero=1 且 is_distributor=1），
 *       此类用户视为正式分销员、允许操作。
 */
class FundsGateService
{
    /** 升级中资金操作阻断提示模板（%s 为操作名，如"提现"/"转账"） */
    private const BLOCK_REASON_TPL = '升级中暂不支持%s，完成分销员课程学习并考试通过成为正式分销员后可%s';

    /**
     * 单次查询用户资金准入相关字段（软删视为不存在）
     *
     * @param int $uid
     * @return array|null
     */
    private static function findActiveUser(int $uid): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        $user = (new Users())->where('id', $uid)
            ->whereNull('del_time')
            ->field('is_zero_distributor,level_v,is_distributor')
            ->find();
        return $user ? $user->toArray() : null;
    }

    /**
     * 是否为"升级中"的 0 元分销员
     *
     * @param array $user findActiveUser 返回的用户行
     * @return bool
     */
    private static function isUpgradingRow(array $user): bool
    {
        return (int)($user['is_zero_distributor'] ?? 0) === 1
            && (int)($user['level_v'] ?? 0) >= 1
            && (int)($user['is_distributor'] ?? 0) === 0;
    }

    /**
     * 不可操作原因（允许操作时返回空串）
     *
     * @param int    $uid
     * @param string $action 操作名（提现/转账）
     * @return string
     */
    public static function blockReason(int $uid, string $action = '提现'): string
    {
        if ($uid <= 0) {
            return '登录状态异常';
        }
        $user = self::findActiveUser($uid);
        if ($user === null) {
            return '用户不存在';
        }
        if (self::isUpgradingRow($user)) {
            return sprintf(self::BLOCK_REASON_TPL, $action, $action);
        }
        return '';
    }

    /**
     * 资金操作准入结果（单次查询，供状态/信息接口一次性输出提现与转账两个维度）
     *
     * @param int $uid
     * @return array{withdraw: string, transfer: string} 各操作的阻断原因（允许时为空串）
     */
    public static function operationBlockReasons(int $uid): array
    {
        if ($uid <= 0) {
            return ['withdraw' => '登录状态异常', 'transfer' => '登录状态异常'];
        }
        $user = self::findActiveUser($uid);
        if ($user === null) {
            return ['withdraw' => '用户不存在', 'transfer' => '用户不存在'];
        }
        if (self::isUpgradingRow($user)) {
            return [
                'withdraw' => sprintf(self::BLOCK_REASON_TPL, '提现', '提现'),
                'transfer' => sprintf(self::BLOCK_REASON_TPL, '转账', '转账'),
            ];
        }
        return ['withdraw' => '', 'transfer' => ''];
    }
}
