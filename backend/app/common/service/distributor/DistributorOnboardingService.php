<?php

namespace app\common\service\distributor;

use app\common\model\course\Course;
use app\common\model\course\UserCourseBenefit;
use app\common\model\user\UserDistributor;
use app\common\model\user\UserRelation;
use app\common\model\user\UserUpgrade;
use app\common\model\Users;

/**
 * 「成为正式分销员」的统一收口（人工设级 与 正式注册完成 共用）
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §10.5（门禁）、
 *       docs/0元分销员改造升级方案.md §3.5 / §3.11 / §3.12 / N6
 *
 * ---------------------------------------------------------------------------
 * 【为什么需要这个类】
 *   后台「设为分销员」历史上**只做了半套**：只写 `users.is_distributor` 与
 *   `user_distributor` 的部分字段，漏掉了「正式注册完成」应有的联动，实测后果：
 *
 *   ① 🔴 **市场归属仍是 4（0 元市场）** → 被排除在「正式下级」之外
 *      （`CheckBonus` N6-a/b：正式下级 = 直推下级中 mark_area ∈ {1,2,3}），
 *      即**不参与上级的 1/2 市场布局判定与奖金结算**；
 *      且 `assignMarket()` 的落位计数也排除市场 4（0 元下级不占用 1/2 名额）。
 *      两处后台入口都不处理它：`setDistributor()` 完全不碰 `user_relation`；
 *      `edit()` 的市场分配条件是 `mark_area == 0`，对 `= 4` 直接跳过。
 *
 *   ② **`users.is_zero_distributor` 未清零** → 后台会员列表一直挂着「升级中」
 *      角标（`public/static/admin/js/users.js` 仅凭该字段判断），
 *      与「已成为正式分销员」的事实矛盾。
 *
 *   ③ **未开通开班课权益** → `CourseService` 已就此打过补丁，注释直言：
 *      「通过后台手动设置为分销员（未走 DistributorService::grantOpenClassBenefits）」。
 *
 * ---------------------------------------------------------------------------
 * 【收口方式】
 *   本类提供**幂等**的 `completeRegistration()`，供三条入口复用：
 *     · `DistributorAdminService::setDistributor()`  后台「分销员管理」页（行内按钮）
 *     · `UsersService::edit()`                       后台「用户管理」页设等级
 *     · `DistributorService` 正式注册完成路径          （原逻辑的规范归属地）
 *
 * ⚠️ **口径确认（2026-10-12 产品确认）**：
 *     · 后台设级**也要**分配正式市场（mark_area 0/4 → 1/2/3）；
 *     · **清零** `is_zero_distributor`；
 *     · **顺手开通**开班课权益。
 *   ⚠️ 有意**不**改动 `users.im_status` —— 正式注册路径会同时开启 IM 并**强制退出登录**
 *      要求用户重新登录，后台设级不应连带把用户踢下线（如需开启请另行确认）。
 */
class DistributorOnboardingService
{
    /**
     * 完成「成为正式分销员」的全部联动（**幂等**，可重复调用）
     *
     * 步骤：
     *   ① 申请记录：不存在则补建（status=5 + 协议豁免），存在则补齐豁免
     *   ② 入驻状态推进到「已注册分销员」（已是 5 则不重复写）
     *   ③ 用户身份：`is_distributor = 1` + `is_zero_distributor = 0`（消除「升级中」）
     *   ④ 正式市场落位：`mark_area` ∈ {0（未入市场）, 4（0 元市场）} → 1/2/3，
     *      并触发上级「1&2 市场布局」校验（可能自动升老板）
     *   ⑤ 开班课权益（幂等）
     *
     * ⚠️ 第 ④ 步**决定佣金归属**，故只在「尚未入正式市场」（0 / 4）时才写；
     *    已落位 1/2/3 的用户绝不会被改写（与 `RegisterService` 的防覆盖口径一致）。
     *
     * @param int $uid        目标用户
     * @param int $operatorId 操作管理员 ID（写入 user_upgrade.act_uid 供审计；自动流程传 0）
     * @return bool 是否执行成功（异常时返回 false 并留痕，**不抛异常**）
     */
    public function completeRegistration(int $uid, int $operatorId = 0): bool
    {
        if ($uid <= 0) {
            return false;
        }

        try {
            // ① 申请记录 + 协议豁免
            UserDistributor::ensureRegistered($uid);

            $now = time();

            // ② 入驻状态推进（幂等：已是「已注册分销员」则不重复写）
            $record = (new UserDistributor())->where('uid', $uid)->find();
            if ($record && (int)$record['status'] !== UserDistributor::STATUS_REGISTERED) {
                $record->isAutoWriteTimestamp(false)->save([
                    'status'        => UserDistributor::STATUS_REGISTERED,
                    // 保留已有签署/培训等历史时间，仅在缺失时补当前
                    'register_time' => (int)$record['register_time'] > 0 ? (int)$record['register_time'] : $now,
                    'update_time'   => $now,
                ]);
            }

            // ③ 身份：正式分销员 + 清零 0 元身份（§3.11/R4「避免身份叠加歧义」）
            (new Users())->where('id', $uid)->whereNull('del_time')->save([
                'is_distributor'      => 1,
                'is_zero_distributor' => 0,
            ]);

            // ④ 正式市场落位（0 / 4 → 1/2/3），并校验上级 1&2 市场布局
            $relation = (new UserRelation())->where('uid', $uid)->find();
            if ($relation && in_array((int)$relation['mark_area'], [0, 4], true)) {
                $referralId = (int)$relation['referral_id'];
                $newArea = $this->assignMarket($referralId);
                (new UserRelation())->where('uid', $uid)->save([
                    'mark_area'        => $newArea,
                    'mark_change_time' => msectime(),
                ]);
                // 落位到市场 1/2 后，校验上级是否已达成「1&2 市场布局」→ 升老板（不触发奖金）
                $this->upgradeReferrerToBoss($referralId, $operatorId);
            }

            // ⑤ 开班课权益（幂等）
            $this->grantOpenClassBenefits($uid);

            return true;
        } catch (\Throwable $e) {
            // 静默失败可观测（工程约定）：留痕供巡检补正
            setErrLog('完成正式分销员联动失败 uid:' . $uid, $e);
            return false;
        }
    }

    /**
     * 直推落位市场分配（搬自 `admin\UsersService`，原为 private，逻辑未改）
     *
     * C3 已确认：落位计数**排除市场 4** —— 0 元下级不占用推荐人 1/2 市场落位名额。
     *
     * @return int 1 / 2 / 3（无推荐人默认市场 1）
     */
    public function assignMarket(int $referralId): int
    {
        if ($referralId <= 0) {
            return 1; // 无推荐人默认市场1
        }
        $count = (new UserRelation())->where(['referral_id' => $referralId])
            ->where('mark_area', '>', 0)
            ->where('mark_area', '<>', 4)
            ->count();
        return $count == 0 ? 1 : ($count == 1 ? 2 : 3);
    }

    /**
     * 上级达成「1&2 市场布局」→ 自动升老板（搬自 `admin\UsersService`，改用公共模型）
     *
     * 原实现使用 `admin\model\Users` / `admin\model\user\UserUpgrade`，二者均为
     * 公共模型的空壳子类（仅 `extends`），故改用公共模型行为完全一致。
     *
     * 触发条件：直推下级中**同时存在** `mark_area=1` 与 `mark_area=2`。
     * 前置：上级须已是分销员及以上（`is_distributor=1` 或 `level_v>=1`）；
     *       0 元未购礼包（level_v=0）在此冻结，由 `CheckBonus` 落位后兑现（§3.12/N6）。
     *
     * @param int $operatorId 操作管理员 ID（审计用；自动流程传 0）
     */
    public function upgradeReferrerToBoss(int $referralId, int $operatorId = 0): void
    {
        if ($referralId <= 0) {
            return;
        }
        $referral = (new Users())->field('id,username,level_v,is_distributor')
            ->where('id', $referralId)
            ->find();
        if (empty($referral) || (int)$referral['level_v'] >= 2) {
            return; // 不存在或已是老板
        }
        if (empty($referral['is_distributor']) && (int)$referral['level_v'] < 1) {
            return;
        }

        $hasArea1 = (new UserRelation())->where(['referral_id' => $referralId, 'mark_area' => 1])->count();
        $hasArea2 = (new UserRelation())->where(['referral_id' => $referralId, 'mark_area' => 2])->count();
        if ($hasArea1 > 0 && $hasArea2 > 0) {
            $before = (int)$referral['level_v'];
            (new Users())->where('id', $referralId)->save([
                'level_v'        => 2,
                'level'          => 2,
                'is_distributor' => 1,
                // 老板是正式身份的最高级别：同步清零 0 元身份标记，
                // 否则后台会员列表会一直挂着「升级中」角标
                'is_zero_distributor' => 0,
            ]);
            // 自动升老板同属「设为分销员」——上级自己也必须补建申请记录，
            // 否则门禁 compute() 无记录 → 直接判无效 → 邀请资格与开班课准入被收回
            UserDistributor::ensureRegistered($referralId);
            (new UserUpgrade())->insert([
                'uid'         => $referralId,
                'username'    => $referral['username'] ?? '',
                'type'        => 1,
                'level'       => $before,
                'hlevel'      => 2,
                'act_type'    => 1,
                'act_uid'     => (string)$operatorId,
                'about'       => '分销员市场布局达成自动升老板',
                'create_time' => msectime(),
                'update_time' => msectime(),
            ]);
        }
    }

    /**
     * 开通/恢复「开班课」学习权益（source=distributor，幂等）
     *
     * 搬自 `api\DistributorService::grantOpenClassBenefits()`（原逻辑未改，
     * 仅改用公共模型）；`DistributorService` 的同名 public 方法已改为委托本方法，
     * 以保持单一实现。
     */
    public function grantOpenClassBenefits(int $uid): void
    {
        try {
            $courses = (new Course())->where('type', Course::TYPE_OPEN_CLASS)
                ->where('status', Course::STATUS_ENABLED)
                ->whereNull('del_time')
                ->column('id');
            if (empty($courses)) {
                return;
            }
            $now = msectime();
            $benefitModel = new UserCourseBenefit();
            foreach ($courses as $cid) {
                $exists = $benefitModel->where('uid', $uid)
                    ->where('course_id', (int)$cid)
                    ->whereNull('del_time')->find();
                if (!empty($exists)) {
                    if ((int)$exists['status'] != UserCourseBenefit::STATUS_VALID
                        || $exists['source'] != UserCourseBenefit::SOURCE_DISTRIBUTOR) {
                        $exists->save([
                            'status'      => UserCourseBenefit::STATUS_VALID,
                            'source'      => UserCourseBenefit::SOURCE_DISTRIBUTOR,
                            'source_sn'   => '',
                            'update_time' => $now,
                        ]);
                    }
                    continue;
                }
                $benefitModel->insertAuto([
                    'uid' => $uid, 'course_id' => (int)$cid,
                    'source' => UserCourseBenefit::SOURCE_DISTRIBUTOR,
                    'source_sn' => '', 'status' => UserCourseBenefit::STATUS_VALID,
                    'expire_time' => 0, 'create_time' => $now, 'update_time' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            setErrLog('开通开班课权益失败 uid=' . $uid, $e);
        }
    }
}
