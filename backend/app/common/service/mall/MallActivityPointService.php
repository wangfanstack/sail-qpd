<?php

namespace app\common\service\mall;

use app\common\model\mall\MallActivity;
use app\common\model\mall\MallActivityGoods;
use app\common\model\mall\MallActivityGrantLog;
use app\common\model\mall\MallActivityLearnGrantLog;
use app\common\model\mall\MallGoods;
use app\common\model\mall\MallOrder;
use app\common\model\mall\MallOrderGoods;
use app\common\model\user\UserPointFreeze;
use app\common\model\Users;
use app\common\service\PointDeductService;
use think\facade\Db;

/**
 * 商城活动 - 积分发放核心服务
 *
 * 设计要点（与"奖金结算"的强一致性方案：结算内独立步骤，可补偿）：
 *  - 在 CheckBonus 礼包结算流程内同步触发本服务，但本服务整体被 try/catch 隔离，
 *    发分异常不会中断/回滚本次奖金结算。
 *  - 每笔发放（订单+商品+活动）使用独立数据库事务，确保"入账 + 写台账"原子一致。
 *  - 通过 (order_id, goods_id, activity_id) 唯一键 + 先查后发实现幂等，避免队列重投重复发分。
 *  - 发放失败写入 status=2 的台账并记录原因，后台"重新发放"可重试，实现可补偿。
 */
class MallActivityPointService
{
    /**
     * 积分流水类型别名（对应 system_water_type.code）
     * 说明：活动类型的流水 code 现由后台参数 activity_type 配置（ActivityTypeService），
     *      本常量仅作参数缺失/非法时的兜底。
     */
    const WATER_TYPE_CODE = 'mallActivityPoint';

    /**
     * 订单结算时触发：按活动配置为买家发放赠送积分
     * 仅处理后台参数 activity_type 中登记为"订单结算发分(order_settle)"链路的活动类型
     * @param int $orderId 订单ID
     * @param int $uid 买家用户ID
     * @return void
     */
    public function grantByOrder(int $orderId, int $uid): void
    {
        // 1. 仅取订单内的商品礼包（礼包独立标识 is_gift=1，旧 type=2 判定在类型重构后已失效；
        //    mall_order_goods 本身无 goods_type 字段，需关联商品表判定）
        $orderGoods = (new MallOrderGoods())
            ->alias('og')
            ->join(['mall_goods' => 'g'], 'g.id = og.goods_id')
            ->where('og.order_id', $orderId)
            ->where('g.is_gift', 1)
            ->whereNull('og.del_time')
            ->field('og.goods_id, og.goods_name, og.quantity')
            ->select();
        if ($orderGoods->isEmpty()) {
            return;
        }

        // 2. 活动类型集合来自后台数组参数（activity_type）；仅处理"订单结算发分"链路的类型，
        //    未配置任何此类类型时直接返回（由 ActivityTypeService 统一兜底，避免参数异常中断发分）
        $typeIds = ActivityTypeService::typeIds(ActivityTypeService::TRIGGER_ORDER_SETTLE);
        if (empty($typeIds)) {
            return;
        }

        $now = msectime();
        $goodsIds = array_column($orderGoods->toArray(), 'goods_id');

        // 3. 查找"进行中 + 有效期覆盖当前时间 + 关联了本单商品礼包"的活动商品配置
        //    同时加载活动的 max_participation 用于参与人次上限检查
        $activityGoods = (new MallActivityGoods())
            ->alias('ag')
            ->join(['mall_activity' => 'a'], 'a.id = ag.activity_id')
            ->where('ag.goods_id', 'in', $goodsIds)
            ->whereIn('a.type', $typeIds)
            ->where('a.status', MallActivity::STATUS_ON)
            ->where('a.start_time', '<=', $now)
            ->where('a.end_time', '>=', $now)
            ->whereNull('a.del_time')
            ->whereNull('ag.del_time')
            ->field('ag.id as ag_id, ag.activity_id, ag.goods_id, ag.coin_id, ag.point, a.type as activity_type, a.name as activity_name, a.max_participation')
            ->select();
        if ($activityGoods->isEmpty()) {
            return;
        }

        $userName = (new Users())->where('id', $uid)->value('username') ?? '';
        $goodsQty = [];
        $goodsNameMap = [];
        foreach ($orderGoods as $og) {
            $goodsQty[$og['goods_id']] = (int)$og['quantity'];
            $goodsNameMap[$og['goods_id']] = (string)($og['goods_name'] ?? '');
        }

        // 4. 逐条活动商品配置发放（互相隔离，单条失败不影响其余）
        //    参与人次上限检查：发放前跳过已达上限的活动；发放后立即自动结束达标活动
        foreach ($activityGoods as $ag) {
            $activityId = (int)$ag['activity_id'];
            $maxParticipation = (int)($ag['max_participation'] ?? 0);

            // 前置检查：当前参与人次是否已达到上限（应对并发/补偿场景）
            if ($maxParticipation > MallActivity::UNLIMITED_PARTICIPATION) {
                $currentCount = $this->countSuccessGrants($activityId);
                if ($currentCount >= $maxParticipation) {
                    // 已达标则自动结束（防御性关闭，避免 status 不一致）
                    MallActivity::autoClose($activityId);
                    setErrLog('商城活动跳过发放（已达参与上限） order=' . $orderId . ' activity=' . $activityId);
                    continue;
                }
            }

            $qty = $goodsQty[$ag['goods_id']] ?? 1;
            $amount = (float)bcmul((string)$ag['point'], (string)max(1, $qty), 4);
            $ok = $this->grantOne(
                $orderId,
                $uid,
                $userName,
                $activityId,
                (string)$ag['activity_name'],
                (int)$ag['goods_id'],
                $goodsNameMap[$ag['goods_id']] ?? '',
                $amount,
                (int)$ag['coin_id'],
                $maxParticipation,
                ActivityTypeService::waterCode((int)$ag['activity_type'])
            );

            // 后置检查：本次发放成功后，判断参与人次是否达到上限
            if ($ok && $maxParticipation > MallActivity::UNLIMITED_PARTICIPATION) {
                $newCount = $this->countSuccessGrants($activityId);
                if ($newCount >= $maxParticipation) {
                    MallActivity::autoClose($activityId);
                }
            }
        }
    }

    /**
     * 单笔发放（幂等 + 独立事务 + 台账）
     * 已成功则跳过；失败写台账并返回 false，由上层记录/重试。
     * @param string $goodsName 商品名称（冗余进台账，后台发放记录直接展示）
     * @param int $maxParticipation 参与人次上限（0=不限）；>0 时在事务内对活动行加锁复核，防并发突破上限
     * @param string $waterCode 流水类型 code（活动类型映射，空则回落默认 code）
     * @return bool 是否发放成功
     */
    public function grantOne(
        int $orderId,
        int $uid,
        string $userName,
        int $activityId,
        string $activityName,
        int $goodsId,
        string $goodsName,
        float $amount,
        int $coinId,
        int $maxParticipation = 0,
        string $waterCode = ''
    ): bool {
        if ($amount <= 0) {
            return true;
        }

        $logModel = new MallActivityGrantLog();
        $unique = [
            'order_id' => $orderId,
            'goods_id' => $goodsId,
            'activity_id' => $activityId,
        ];

        // 幂等：已成功发放则跳过（应对队列 at-least-once 重投）
        $exist = $logModel->where($unique)->find();
        if (!empty($exist) && (int)$exist['status'] === MallActivityGrantLog::STATUS_SUCCESS) {
            return true;
        }

        $activityName = mb_substr($activityName, 0, 100);
        $skipReason = ''; // 非空表示本次未发放（活动关闭/已达上限），与"发放失败"区分
        try {
            Db::transaction(function () use ($orderId, $uid, $userName, $activityId, $activityName, $goodsId, $goodsName, $amount, $coinId, $maxParticipation, $waterCode, $logModel, $exist, &$skipReason) {
                // 参与人次上限：事务内对活动行加锁（FOR UPDATE）后复核，
                // 串行化同一活动的并发发放，杜绝"前置count通过→并发发放"导致的超发
                if ($maxParticipation > MallActivity::UNLIMITED_PARTICIPATION) {
                    $activity = (new MallActivity())->where('id', $activityId)->whereNull('del_time')->lock(true)->find();
                    if (empty($activity) || (int)$activity['status'] !== MallActivity::STATUS_ON) {
                        $skipReason = '活动已关闭或不存在';
                        return;
                    }
                    if ($this->countSuccessGrants($activityId) >= $maxParticipation) {
                        MallActivity::autoClose($activityId); // 已达上限：关闭活动并跳过本次发放
                        $skipReason = '活动参与人次已达上限';
                        return;
                    }
                }

                // 无缝入账现有积分体系：币种/流水别名/来源标记(about=活动名)/from_id=订单ID
                account($uid)
                    ->coinId($coinId)
                    ->typeCode($waterCode !== '' ? $waterCode : self::WATER_TYPE_CODE)
                    ->fromId($orderId)
                    ->fromUid($uid)
                    ->about($activityName)
                    ->send($amount);

                // 写入积分冻结明细（与入账同一事务，原子一致；冻结期内不可兑换）
                (new PointDeductService())->writeFreezeRecord(
                    $uid,
                    $coinId,
                    (float)$amount,
                    $orderId,
                    UserPointFreeze::TYPE_MALL_ACTIVITY
                );

                $now = msectime();
                $logData = [
                    'activity_id' => $activityId,
                    'activity_name' => $activityName,
                    'order_id' => $orderId,
                    'uid' => $uid,
                    'username' => $userName,
                    'goods_id' => $goodsId,
                    'goods_name' => mb_substr($goodsName, 0, 200),
                    'coin_id' => $coinId,
                    'point' => $amount,
                    'status' => MallActivityGrantLog::STATUS_SUCCESS,
                    'err_msg' => '',
                    'update_time' => $now,
                ];
                if (!empty($exist)) {
                    $logModel->where('id', $exist['id'])->save($logData);
                } else {
                    $logData['create_time'] = $now;
                    $logModel->insertAuto($logData);
                }
            });

            if ($skipReason !== '') {
                // 未发放（非失败）：仅记日志便于运营排查，不写失败台账（重试无意义）
                setErrLog('商城活动跳过发放 order=' . $orderId . ' activity=' . $activityId . ' 原因=' . $skipReason);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            // 可补偿：写失败台账，后台可重试
            $this->writeFailLog($orderId, $uid, $userName, $activityId, $activityName, $goodsId, $goodsName, $amount, $coinId, $e->getMessage());
            setErrLog('商城活动发放积分失败 order=' . $orderId . ' activity=' . $activityId . ' goods=' . $goodsId, $e);
            return false;
        }
    }

    /**
     * 后台"重新发放"：针对失败台账重试
     * @param int $logId 台账ID
     * @return array ['code'=>1成功/0失败, 'msg'=>提示]
     */
    public function retryGrant(int $logId): array
    {
        $log = (new MallActivityGrantLog())
            ->where('id', $logId)
            ->where('status', MallActivityGrantLog::STATUS_FAIL)
            ->find();
        if (empty($log)) {
            return ['code' => 0, 'msg' => '记录不存在或已成功'];
        }

        $activityId = (int)$log['activity_id'];

        // 参与人次上限检查：重试前验证活动是否仍有额度
        $activity = (new MallActivity())->where('id', $activityId)->whereNull('del_time')->find();
        if (empty($activity)) {
            return ['code' => 0, 'msg' => '活动已删除'];
        }
        $maxParticipation = (int)($activity['max_participation'] ?? 0);
        if ($maxParticipation > MallActivity::UNLIMITED_PARTICIPATION) {
            $currentCount = $this->countSuccessGrants($activityId);
            if ($currentCount >= $maxParticipation) {
                MallActivity::autoClose($activityId);
                return ['code' => 0, 'msg' => '活动参与人次已达上限，已自动结束，无法重试'];
            }
        }
        if ((int)$activity['status'] !== MallActivity::STATUS_ON) {
            return ['code' => 0, 'msg' => '活动已关闭'];
        }

        // 重新读取当前有效的活动商品配置（活动/关联可能被编辑）
        $ag = (new MallActivityGoods())
            ->where(['activity_id' => $log['activity_id'], 'goods_id' => $log['goods_id']])
            ->whereNull('del_time')
            ->find();
        if (empty($ag)) {
            return ['code' => 0, 'msg' => '活动商品关联已失效，无法重试'];
        }

        // 商品名称：优先用台账冗余值，历史台账未记录时回退查商品表
        $goodsName = (string)($log['goods_name'] ?? '');
        if ($goodsName === '') {
            $goodsName = (string)((new MallGoods())->where('id', (int)$log['goods_id'])->value('name') ?? '');
        }

        // 流水类型：按活动当前类型反查映射（配置调整后按最新配置执行）
        $waterCode = ActivityTypeService::waterCode((int)$activity['type']);

        $ok = $this->grantOne(
            (int)$log['order_id'],
            (int)$log['uid'],
            (string)$log['username'],
            $activityId,
            (string)$log['activity_name'],
            (int)$log['goods_id'],
            $goodsName,
            (float)$log['point'],
            (int)$ag['coin_id'],
            $maxParticipation,
            $waterCode
        );

        // 重试成功后检查是否达到上限
        if ($ok && $maxParticipation > MallActivity::UNLIMITED_PARTICIPATION) {
            $newCount = $this->countSuccessGrants($activityId);
            if ($newCount >= $maxParticipation) {
                MallActivity::autoClose($activityId);
            }
        }

        return $ok ? ['code' => 1, 'msg' => '重新发放成功'] : ['code' => 0, 'msg' => '重新发放失败，请查看失败原因'];
    }

    /**
     * 统计某活动已成功发放的参与人次
     * @param int $activityId
     * @return int
     */
    private function countSuccessGrants(int $activityId): int
    {
        return (int)(new MallActivityGrantLog())
            ->where('activity_id', $activityId)
            ->where('status', MallActivityGrantLog::STATUS_SUCCESS)
            ->whereNull('del_time')
            ->count();
    }

    /**
     * 写/更新失败台账（自身异常不抛出，避免影响主流程）
     */
    private function writeFailLog(
        int $orderId,
        int $uid,
        string $userName,
        int $activityId,
        string $activityName,
        int $goodsId,
        string $goodsName,
        float $amount,
        int $coinId,
        string $errMsg
    ): void {
        try {
            $logModel = new MallActivityGrantLog();
            $unique = ['order_id' => $orderId, 'goods_id' => $goodsId, 'activity_id' => $activityId];
            $exist = $logModel->where($unique)->find();
            $now = msectime();
            $data = [
                'activity_id' => $activityId,
                'activity_name' => $activityName,
                'order_id' => $orderId,
                'uid' => $uid,
                'username' => $userName,
                'goods_id' => $goodsId,
                'goods_name' => mb_substr($goodsName, 0, 200),
                'coin_id' => $coinId,
                'point' => $amount,
                'status' => MallActivityGrantLog::STATUS_FAIL,
                'err_msg' => mb_substr($errMsg, 0, 500),
                'update_time' => $now,
            ];
            if (!empty($exist)) {
                $logModel->where('id', $exist['id'])->save($data);
            } else {
                $data['create_time'] = $now;
                $logModel->insertAuto($data);
            }
        } catch (\Throwable $e2) {
            setErrLog('写商城活动发放失败台账异常', $e2);
        }
    }

    /* ===================== 学习课程送积分（活动类型 type=3 / 触发链路 learn_settle） ===================== */

    /**
     * 培训完成时触发：按分销员已购礼包在本活动中的配置发放积分
     *
     * 规则（产品确认口径）：
     *  - 触发时机：分销员完成培训（全部启用中的开班课学完，user_distributor.status 2→3）后由
     *    DistributorService::completeTraining() 调用（手动/自动两条入口共用同一触发点）；
     *  - 金额取值：该用户「已购礼包」与「活动已配置礼包」的交集中，取积分数额最高的一档（数量按 1 计）；
     *  - 活动命中：sort 降序、其次 id 升序（即"首个满足的活动"），活动内再按积分数额降序；
     *  - 发放次数：全局每位用户只成功发放一次（台账唯一键 uk_uid 兜底）。
     *
     * 本方法整体收敛异常，失败不影响调用方（失败台账可由后台"重新发放"补偿）。
     * @param int $uid 用户ID
     * @return void
     */
    public function grantByLearnSettle(int $uid): void
    {
        try {
            if ($uid <= 0) {
                return;
            }

            // 1. 活动类型来自后台数组参数：仅处理登记为"学习结算发分(learn_settle)"链路的类型（当前为 3）
            $typeIds = ActivityTypeService::typeIds(ActivityTypeService::TRIGGER_LEARN_SETTLE);
            if (empty($typeIds)) {
                return;
            }

            // 2. 用户已购礼包商品集合（无已购礼包则无可发放，直接跳过）
            $giftGoodsIds = $this->userPurchasedGiftGoods($uid);
            if (empty($giftGoodsIds)) {
                return;
            }

            // 3. 命中活动配置：取"首个满足的活动"内积分数额最高的一档
            $now = msectime();
            $activityGoods = (new MallActivityGoods())
                ->alias('ag')
                ->join(['mall_activity' => 'a'], 'a.id = ag.activity_id')
                ->whereIn('ag.goods_id', $giftGoodsIds)
                ->whereIn('a.type', $typeIds)
                ->where('a.status', MallActivity::STATUS_ON)
                ->where('a.start_time', '<=', $now)
                ->where('a.end_time', '>=', $now)
                ->whereNull('a.del_time')
                ->whereNull('ag.del_time')
                ->field('ag.id as ag_id, ag.activity_id, ag.goods_id, ag.goods_name, ag.coin_id, ag.point, a.type as activity_type, a.name as activity_name, a.max_participation')
                ->order('a.sort', 'desc')
                ->order('a.id', 'asc')
                ->order('ag.point', 'desc')
                ->order('ag.id', 'asc')
                ->limit(50)
                ->select()
                ->toArray();
            if (empty($activityGoods)) {
                return;
            }

            $hit = $activityGoods[0];
            $activityId = (int)$hit['activity_id'];
            $maxParticipation = (int)($hit['max_participation'] ?? 0);

            $userName = (new Users())->where('id', $uid)->value('username') ?? '';

            // 前置检查：已达参与人次上限则自动结束活动，并落一条失败台账供后台"重新发放"
            // （培训完成仅触发一次，不落台账将导致该用户永久漏发；若产品确认"名额用尽即不发"，可恢复为仅记日志）
            if ($maxParticipation > MallActivity::UNLIMITED_PARTICIPATION
                && $this->countLearnSuccessGrants($activityId) >= $maxParticipation) {
                MallActivity::autoClose($activityId);
                $this->writeLearnFailLog(
                    $uid,
                    (string)$userName,
                    $activityId,
                    (string)$hit['activity_name'],
                    (int)$hit['goods_id'],
                    (string)($hit['goods_name'] ?? ''),
                    (float)$hit['point'],
                    (int)$hit['coin_id'],
                    '活动参与人次已达上限，已自动结束'
                );
                setErrLog('学习课程送积分跳过发放（已达参与上限，已落失败台账待重发） uid=' . $uid . ' activity=' . $activityId);
                return;
            }

            $ok = $this->grantLearnOne(
                $uid,
                (string)$userName,
                $activityId,
                (string)$hit['activity_name'],
                (int)$hit['goods_id'],
                (string)($hit['goods_name'] ?? ''),
                (float)$hit['point'],
                (int)$hit['coin_id'],
                $maxParticipation,
                ActivityTypeService::waterCode((int)$hit['activity_type'])
            );

            // 后置检查：本次发放成功后判断参与人次是否达到上限
            if ($ok && $maxParticipation > MallActivity::UNLIMITED_PARTICIPATION
                && $this->countLearnSuccessGrants($activityId) >= $maxParticipation) {
                MallActivity::autoClose($activityId);
            }
        } catch (\Throwable $e) {
            setErrLog('学习课程送积分发放异常 uid=' . $uid, $e);
        }
    }

    /**
     * 学习送积分单笔发放（幂等 + 独立事务 + 台账）
     *
     * 幂等："先查后发"（台账已有成功记录即跳过）+ 唯一键 uk_uid 兜底（并发重复键视为已发放）。
     * 事务：入账 + 冻结 + 台账写在同一事务内，保证原子一致；若调用方已处于事务中则并入外层事务。
     *
     * @param string $goodsName 命中礼包名称（冗余进台账，后台记录直接展示）
     * @param int $maxParticipation 参与人次上限（0=不限）；>0 时事务内对活动行加锁复核，防并发突破上限
     * @param string $waterCode 流水类型 code（活动类型映射，空则回落学习链路默认 code）
     * @return bool 是否发放成功
     */
    public function grantLearnOne(
        int $uid,
        string $userName,
        int $activityId,
        string $activityName,
        int $goodsId,
        string $goodsName,
        float $amount,
        int $coinId,
        int $maxParticipation = 0,
        string $waterCode = ''
    ): bool {
        if ($amount <= 0) {
            return true;
        }

        $logModel = new MallActivityLearnGrantLog();
        $exist = $logModel->where('uid', $uid)->find();
        if (!empty($exist) && (int)$exist['status'] === MallActivityLearnGrantLog::STATUS_SUCCESS) {
            // 全局只发一次：已成功发放则跳过
            return true;
        }

        $activityName = mb_substr($activityName, 0, 100);
        $skipReason = ''; // 非空表示本次未发放（活动关闭/已达上限），与"发放失败"区分
        try {
            Db::transaction(function () use ($uid, $userName, $activityId, $activityName, $goodsId, $goodsName, $amount, $coinId, $maxParticipation, $waterCode, $logModel, $exist, &$skipReason) {
                // 参与人次上限：事务内对活动行加锁（FOR UPDATE）后复核，串行化同一活动的并发发放
                if ($maxParticipation > MallActivity::UNLIMITED_PARTICIPATION) {
                    $activity = (new MallActivity())->where('id', $activityId)->whereNull('del_time')->lock(true)->find();
                    if (empty($activity) || (int)$activity['status'] !== MallActivity::STATUS_ON) {
                        $skipReason = '活动已关闭或不存在';
                        return;
                    }
                    if ($this->countLearnSuccessGrants($activityId) >= $maxParticipation) {
                        MallActivity::autoClose($activityId); // 已达上限：关闭活动并跳过本次发放
                        $skipReason = '活动参与人次已达上限';
                        return;
                    }
                }

                // 无缝入账现有积分体系：币种/流水别名/来源标记(about=活动名)/from_id=活动ID
                account($uid)
                    ->coinId($coinId)
                    ->typeCode($waterCode !== '' ? $waterCode : ActivityTypeService::LEARN_WATER_CODE)
                    ->fromId($activityId)
                    ->fromUid($uid)
                    ->about($activityName)
                    ->send($amount);

                // 写入积分冻结明细（与入账同一事务，原子一致；冻结期内不可兑换）
                (new PointDeductService())->writeFreezeRecord(
                    $uid,
                    $coinId,
                    (float)$amount,
                    $activityId,
                    UserPointFreeze::TYPE_MALL_ACTIVITY
                );

                $now = msectime();
                $logData = [
                    'activity_id' => $activityId,
                    'activity_name' => $activityName,
                    'uid' => $uid,
                    'username' => $userName,
                    'goods_id' => $goodsId,
                    'goods_name' => mb_substr($goodsName, 0, 200),
                    'coin_id' => $coinId,
                    'point' => $amount,
                    'status' => MallActivityLearnGrantLog::STATUS_SUCCESS,
                    'err_msg' => '',
                    'update_time' => $now,
                ];
                if (!empty($exist)) {
                    $logModel->where('id', $exist['id'])->save($logData);
                } else {
                    $logData['create_time'] = $now;
                    $logModel->insertAuto($logData);
                }
            });

            if ($skipReason !== '') {
                // 未发放（非失败）：仅记日志便于运营排查，不写失败台账（重试无意义）
                setErrLog('学习课程送积分跳过发放 uid=' . $uid . ' activity=' . $activityId . ' 原因=' . $skipReason);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            // 并发唯一键冲突：说明另一请求已发放成功（全局只发一次），视为成功不再重试。
            // 必须同时命中本表唯一键名 uk_uid，避免其它 Duplicate 异常被误判为"已发放"而静默漏发
            $isLearnLogDuplicate = stripos($e->getMessage(), 'Duplicate') !== false
                && stripos($e->getMessage(), 'uk_uid') !== false;
            if ($isLearnLogDuplicate) {
                setErrLog('学习课程送积分并发重复发放已忽略 uid=' . $uid . ' activity=' . $activityId);
                return true;
            }
            // 可补偿：写失败台账，后台可重试
            $this->writeLearnFailLog($uid, $userName, $activityId, $activityName, $goodsId, $goodsName, $amount, $coinId, $e->getMessage());
            setErrLog('学习课程送积分发放失败 uid=' . $uid . ' activity=' . $activityId . ' goods=' . $goodsId, $e);
            return false;
        }
    }

    /**
     * 后台"重新发放"：针对学习送积分失败台账重试
     * @param int $logId 台账ID
     * @return array ['code'=>1成功/0失败, 'msg'=>提示]
     */
    public function retryLearnGrant(int $logId): array
    {
        $log = (new MallActivityLearnGrantLog())
            ->where('id', $logId)
            ->where('status', MallActivityLearnGrantLog::STATUS_FAIL)
            ->find();
        if (empty($log)) {
            return ['code' => 0, 'msg' => '记录不存在或已成功'];
        }

        $activityId = (int)$log['activity_id'];
        $activity = (new MallActivity())->where('id', $activityId)->whereNull('del_time')->find();
        if (empty($activity)) {
            return ['code' => 0, 'msg' => '活动已删除'];
        }
        if ((int)$activity['status'] !== MallActivity::STATUS_ON) {
            return ['code' => 0, 'msg' => '活动已关闭'];
        }
        $maxParticipation = (int)($activity['max_participation'] ?? 0);
        if ($maxParticipation > MallActivity::UNLIMITED_PARTICIPATION
            && $this->countLearnSuccessGrants($activityId) >= $maxParticipation) {
            MallActivity::autoClose($activityId);
            return ['code' => 0, 'msg' => '活动参与人次已达上限，已自动结束，无法重试'];
        }

        // 重新读取当前有效的活动礼包配置（活动/关联可能被编辑）
        $ag = (new MallActivityGoods())
            ->where(['activity_id' => $log['activity_id'], 'goods_id' => $log['goods_id']])
            ->whereNull('del_time')
            ->find();
        if (empty($ag)) {
            return ['code' => 0, 'msg' => '活动礼包配置已失效，无法重试'];
        }

        // 流水类型：按活动当前类型反查映射（配置调整后按最新配置执行）
        $waterCode = ActivityTypeService::waterCode((int)$activity['type']);

        $ok = $this->grantLearnOne(
            (int)$log['uid'],
            (string)$log['username'],
            $activityId,
            (string)$log['activity_name'],
            (int)$log['goods_id'],
            (string)$log['goods_name'],
            (float)$log['point'],
            (int)$ag['coin_id'],
            $maxParticipation,
            $waterCode
        );

        if ($ok && $maxParticipation > MallActivity::UNLIMITED_PARTICIPATION
            && $this->countLearnSuccessGrants($activityId) >= $maxParticipation) {
            MallActivity::autoClose($activityId);
        }

        return $ok ? ['code' => 1, 'msg' => '重新发放成功'] : ['code' => 0, 'msg' => '重新发放失败，请查看失败原因'];
    }

    /**
     * 取用户「已购礼包」商品ID集合
     *
     * 口径：mall_order 中 is_gift=1 且已付清（status>=1）、未取消（status_cx=0）、未退款（status_re 为 NULL/0/3）；
     *      优先取订单的 gift_id；历史订单 gift_id=0 时回退取订单商品父行（combo_id=0）且商品 is_gift=1 的 goods_id。
     * @param int $uid
     * @return int[]
     */
    private function userPurchasedGiftGoods(int $uid): array
    {
        $orders = (new MallOrder())
            ->where('uid', $uid)
            ->where('is_gift', 1)
            ->where('status', '>=', 1)
            ->where('status_cx', 0)
            ->where(function ($query) {
                $query->whereNull('status_re')->whereOr('status_re', 'in', [0, 3]);
            })
            ->whereNull('del_time')
            ->field('id,gift_id')
            // 不加 limit：单用户礼包订单数量天然有限，避免截断漏掉积分更高的礼包档位（"取最高档"依赖完整集合）
            ->order('id', 'desc')
            ->select()
            ->toArray();
        if (empty($orders)) {
            return [];
        }

        $goodsIds = [];
        $fallbackOrderIds = [];
        foreach ($orders as $order) {
            $giftId = (int)($order['gift_id'] ?? 0);
            if ($giftId > 0) {
                $goodsIds[] = $giftId;
            } else {
                // 历史订单未回填 gift_id：回退按订单商品父行定位礼包
                $fallbackOrderIds[] = (int)$order['id'];
            }
        }
        if (!empty($fallbackOrderIds)) {
            $fallbackGoods = (new MallOrderGoods())
                ->alias('og')
                ->join(['mall_goods' => 'g'], 'g.id = og.goods_id')
                ->whereIn('og.order_id', $fallbackOrderIds)
                ->where('og.combo_id', 0)
                ->where('g.is_gift', 1)
                ->whereNull('og.del_time')
                ->column('og.goods_id');
            foreach ((array)$fallbackGoods as $gid) {
                $goodsIds[] = (int)$gid;
            }
        }

        return array_values(array_unique(array_filter($goodsIds)));
    }

    /**
     * 统计某活动学习送积分已成功发放的人次
     * @param int $activityId
     * @return int
     */
    private function countLearnSuccessGrants(int $activityId): int
    {
        return (int)(new MallActivityLearnGrantLog())
            ->where('activity_id', $activityId)
            ->where('status', MallActivityLearnGrantLog::STATUS_SUCCESS)
            ->whereNull('del_time')
            ->count();
    }

    /**
     * 写/更新学习送积分失败台账（自身异常不抛出，避免影响主流程）
     * @param string $errMsg 失败原因
     */
    private function writeLearnFailLog(
        int $uid,
        string $userName,
        int $activityId,
        string $activityName,
        int $goodsId,
        string $goodsName,
        float $amount,
        int $coinId,
        string $errMsg
    ): void {
        try {
            $logModel = new MallActivityLearnGrantLog();
            $exist = $logModel->where('uid', $uid)->find();
            $now = msectime();
            $data = [
                'activity_id' => $activityId,
                'activity_name' => mb_substr($activityName, 0, 100),
                'uid' => $uid,
                'username' => $userName,
                'goods_id' => $goodsId,
                'goods_name' => mb_substr($goodsName, 0, 200),
                'coin_id' => $coinId,
                'point' => $amount,
                'status' => MallActivityLearnGrantLog::STATUS_FAIL,
                'err_msg' => mb_substr($errMsg, 0, 500),
                'update_time' => $now,
            ];
            if (!empty($exist)) {
                // 已有成功记录时绝不覆盖为失败：否则后台"重新发放"会再次入账，造成重复发放
                if ((int)$exist['status'] === MallActivityLearnGrantLog::STATUS_SUCCESS) {
                    return;
                }
                $logModel->where('id', $exist['id'])->save($data);
            } else {
                $data['create_time'] = $now;
                $logModel->insertAuto($data);
            }
        } catch (\Throwable $e2) {
            setErrLog('写学习送积分失败台账异常', $e2);
        }
    }
}
