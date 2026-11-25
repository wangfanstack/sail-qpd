<?php

namespace app\common\service\distributor;

use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\esign\EsignSignFlow;
use app\common\model\user\UserDistributor;
use app\common\service\esign\EsignClient;
use support\Redis;

/**
 * 协议有效性门禁（D14）—— 单一判定入口
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §10.5
 *
 * 判定顺序（短路）：
 *   ① `agreement_exempt == 1`                    → 有效（D11 豁免，**必须前置**）
 *   ② `resign_status == 1`                       → 无效（待重签）
 *   ③ 存在 `env=当前环境` 且 `status=2` 的签署记录 → 有效
 *   ④ 其它                                        → 无效
 *
 * ⚠️ **不含到期判断**（D12：e签宝自动续签）。
 * ⚠️ **fail-closed**：缓存异常时按「无效」处理并告警，**不得降级为放行**。
 *
 * 接入点（调用方）：
 *   - 邀请资格：`UserDistributor::isEligibleInviter()`（覆盖注册 / 绑定 / 后台校验）
 *   - 提现申请：**不做后端拦截**（D14，仅前端引导）
 *   - 奖金结算：仅告警
 *
 * ⚠️ **开班课准入已不再走本门禁**（2026-10 产品确认）：开班课是**已付费权益**，
 *    需要覆盖存量承诺书（`user_distributor.sign_time > 0`），而本门禁只认
 *    e签宝完成记录 + 豁免 —— 若继续复用，所有"买包 + 签承诺书"的存量用户
 *    升级后会**全部失去开班课**。故开班课改用 `UserDistributor::hasSignedAgreement()`。
 *
 *    两层口径**刻意分开**，不要为了"减少实现"再合并：
 *      · 开班课（isEligible）    → 放宽，含存量协议（已付费权益不能让用户白买）
 *      · 邀请资格（isEligibleInviter）→ 保持严格，待重签者不得拉人（对外安全边界）
 */
class AgreementGateService
{
    /** 门禁结果缓存键前缀 */
    private const CACHE_KEY = 'esign:agree:';
    /** 缓存 TTL（秒） */
    private const CACHE_TTL = 300;

    /**
     * 用户当前是否持有有效协议
     */
    public static function hasValidAgreement(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }

        // 读缓存（fail-closed：缓存异常按无效处理）
        try {
            $cached = Redis::get(self::CACHE_KEY . $uid);
        } catch (\Throwable $e) {
            setErrLog('协议门禁缓存读取失败，按无效处理 uid=' . $uid, $e);
            return false;
        }
        if ($cached === '1' || $cached === 1) {
            return true;
        }
        if ($cached === '0' || $cached === 0) {
            return false;
        }

        $valid = self::compute($uid);

        // 写缓存失败不影响本次结果（下次仍可回源计算）
        try {
            Redis::set(self::CACHE_KEY . $uid, $valid ? '1' : '0', 'ex', self::CACHE_TTL);
        } catch (\Throwable $e) {
            setErrLog('协议门禁缓存写入失败 uid=' . $uid, $e);
        }
        return $valid;
    }

    /**
     * 写后失效：签署完成 / 重签完成 / 豁免变更 / 身份恢复时调用
     */
    public static function invalidate(int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        try {
            Redis::del(self::CACHE_KEY . $uid);
        } catch (\Throwable $e) {
            setErrLog('协议门禁缓存清理失败 uid=' . $uid, $e);
        }
    }

    /**
     * 回源计算（不含缓存）
     */
    private static function compute(int $uid): bool
    {
        // ⚠️ 只选取本方法**实际使用**的字段：门禁在邀请资格 / 开班课的热路径上，
        //    多选一个未使用的列只会平白引入一个「列不存在即 500」的失败面，
        //    且这些接入点没有 try/catch 兜底。
        //    判定顺序见 §10.5：豁免 → 待重签 → 已完成签署记录，**不涉及 status**。
        $record = (new UserDistributor())->where('uid', $uid)
            ->whereNull('del_time')
            ->field('resign_status,agreement_exempt')
            ->find();

        // 无入驻记录：不具备分销员身份，门禁不适用（由各接入点自身的身份判定拦截）
        if (empty($record)) {
            return false;
        }

        // ① D11 豁免（必须前置，豁免人群无签署记录）
        if ((int)($record['agreement_exempt'] ?? 0) === 1) {
            return true;
        }

        // ② 待重签 → 无效
        if ((int)($record['resign_status'] ?? 0) === 1) {
            return false;
        }

        // ②' 后台白名单跳过签署（skip_steps bit1）→ 视为持有有效协议
        //（与后台「跳步」配置一致；置于重签之后，保证「待重签」仍强制阻断）
        if (DistributorUnlockWhitelist::hasSkipStep($uid, DistributorUnlockWhitelist::SKIP_STEP_SIGN)) {
            return true;
        }

        // ③ 存在当前环境下已完成的签署记录 → 有效
        return EsignSignFlow::hasFinished($uid, EsignClient::env());
    }
}
