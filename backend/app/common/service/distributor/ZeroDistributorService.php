<?php

namespace app\common\service\distributor;

use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\user\UserDistributor;
use app\common\model\user\UserRelation;
use app\common\model\user\UserUpgrade;
use app\common\model\Users;
use think\facade\Db;

/**
 * 0 元分销员落位后的状态联动与级别兑现
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §13.4 约束 4
 *
 * **为什么需要抽为公共服务**：`status 1→2` 在「先签后购」路径中本应由购礼包落位
 * 逻辑驱动，该逻辑**同时承担级别兑现**（1/2 市场布局 → level_v=2 + 写 user_upgrade）。
 * 签署链路若抢先置 `status=2`，落位逻辑的 `status === STATUS_WAIT_SIGN` 前置条件
 * 不再成立 → 用户永久丢失晋级结果。故签署链路遇到「0 元已签 + 已购礼包 + 未落位」
 * 异常态时，必须调用本服务做**落位补偿**，而不是直接推进状态。
 *
 * 本服务为「落位状态联动 + 级别兑现」的**唯一实现**，由
 *   - 购礼包落位主链路（CheckBonus::settleZeroDistributorAfterFall 委托本服务）
 *   - 签署链路落位兜底（DistributorService::markSigned）
 * 共用，避免逻辑复制漂移。
 */
class ZeroDistributorService
{
    /**
     * 落位补偿：入驻状态联动 + 级别条件兑现
     *
     * ① 入驻状态：已签署协议（zero_signed=1）且仍停留 status=1 者 → status=2（待培训）。
     * ② 级别兑现：直推下级同时存在市场 1 与市场 2（1/2 布局）→ level_v=2（老板）+ user_upgrade。
     *    布局未达成时保持落位基础级别（无正式下级同样给 1，由落位主链路负责）。
     *
     * 幂等：重复调用不重复推进状态、不重复写晋级记录（level_v 只升不降）。
     * 失败不抛异常（不阻断调用方主流程），统一 setErrLog 留痕供巡检补正。
     *
     * @param int    $userId
     * @param string $userName 用于 user_upgrade.username
     * @return bool 是否成功完成（含幂等场景）
     */
    public static function settleAfterFall(int $userId, string $userName = ''): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            // ① 入驻状态联动
            $record = (new UserDistributor())->where('uid', $userId)->whereNull('del_time')->find();
            if ($record
                && (int)$record['status'] === UserDistributor::STATUS_WAIT_SIGN
                && UserDistributor::isZeroSignSatisfiedByRecord(
                    $record->toArray(),
                    DistributorUnlockWhitelist::getSkipSteps($userId)
                )) {
                $saved = $record->save([
                    'status'      => UserDistributor::STATUS_WAIT_TRAINING,
                    // update_time 列为 bigint(13) 毫秒（工程统一约定）
                    'update_time' => msectime(),
                ]);
                if ($saved === false) {
                    // 静默失败可观测：留痕供巡检补正
                    setErrLog('0元分销员落位后状态推进失败(待补正)_uid:' . $userId);
                }
                // 状态推进成功后，门禁缓存需失效（协议有效性依赖签署记录，非 status，此处仍清一次更稳）
                \support\Redis::del('esign:agree:' . $userId);
            }

            // ② 级别条件兑现：直推下级同时存在市场 1 与市场 2 → level_v=2（老板）
            $relationModel = new UserRelation();
            $hasArea1 = $relationModel->where(['referral_id' => $userId, 'mark_area' => 1])->count();
            $hasArea2 = $relationModel->where(['referral_id' => $userId, 'mark_area' => 2])->count();
            if ($hasArea1 <= 0 || $hasArea2 <= 0) {
                return true; // 布局未达成：保持落位基础级别
            }

            $usersModel = new Users();
            $curLevelV = (int)$usersModel->where('id', $userId)->value('level_v');
            if ($curLevelV >= 2) {
                return true; // 已是老板（幂等）
            }

            Db::startTrans();
            try {
                $usersModel->where('id', $userId)->save(['level_v' => 2]);
                $existsUpgrade = (new UserUpgrade())
                    ->where('uid', $userId)
                    ->where('type', 1)
                    ->where('level', 1)
                    ->where('hlevel', 2)
                    ->count();
                if (!$existsUpgrade) {
                    (new UserUpgrade())->save([
                        'uid'         => $userId,
                        'username'    => $userName,
                        'level'       => 1,
                        'hlevel'      => 2,
                        'type'        => 1,
                        'act_uid'     => $userId,
                        'act_type'    => 0,
                        'create_time' => msectime(),
                        'desc'        => '0元分销员购礼包落位后按当时条件兑现老板',
                    ]);
                }
                Db::commit();
            } catch (\Exception $e) {
                Db::rollback();
                setErrLog('0元分销员级别兑现写入失败', $e);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            // 兑现失败不阻断落位主流程（允许后续巡检/事件补正）
            setErrLog('0元分销员落位后状态与级别兑现失败', $e);
            return false;
        }
    }
}
