<?php

namespace app\common\service;

use app\common\model\finance\FinanceWater;
use app\common\model\system\SystemCoin;
use app\common\model\user\UserAccount;
use app\common\model\user\UserPointFreeze;
use app\common\model\Users;
use support\Log;
use think\facade\Db;

/**
 * 积分扣减服务
 *
 * 功能：
 *  1) deductOnBonusCredit()  佣金入账扣积分（仅扣可用积分余额 amount，不受冻结期限制，异常仅记日志不阻断入账）
 *  2) deductForExchange()    积分兑换扣减函数（仅扣未冻结期的可用积分，不足则拒绝兑换）
 *  3) getAvailable()        可用积分查询（可用 = 账户可用余额 - 未到期冻结积分和；冻结明细仅作时间维度判断依据，不释放）
 *
 * 配置（sysConfig('bonus')）：
 *  - deduct_coin_id      积分币种id（默认 2，消费积分）
 *  - point_freeze_months 积分冻结月数（默认 3 个月）
 */
class PointDeductService
{
    // 流水类型码
    const WATER_TYPE_DEDUCT = 'pointDeduct';    // 佣金入账扣积分
    const WATER_TYPE_EXCHANGE = 'pointExchange'; // 积分兑换扣减

    /**
     * 获取积分币种id
     * @return int
     */
    public function getDeductCoinId(): int
    {
        $cfg = sysConfig('bonus') ?? [];
        return (int)($cfg['deduct_coin_id'] ?? 2);
    }

    /**
     * 获取积分冻结月数
     * @return int
     */
    public function getFreezeMonths(): int
    {
        $cfg = sysConfig('bonus') ?? [];
        return (int)($cfg['point_freeze_months'] ?? 3);
    }

    /**
     * 佣金入账扣积分（旁路扣减，绝不阻断入账）
     *
     * 使用条件：在佣金实际入账成功后调用；扣减失败/积分不足仅记日志，不影响佣金入账结果。
     * 扣减规则：仅扣可用积分余额 amount（不扣冻结 d_amount，不判断/处理任何冻结记录），扣完即止；
     * 不受积分冻结期限制。
     *
     * @param int $uid 用户id
     * @param float $creditAmount 本次入账佣金金额（对应需扣积分额度）
     * @return void
     */
    public function deductOnBonusCredit(int $uid, float $creditAmount): void
    {
        try {
            $coinId = $this->getDeductCoinId();
            if ($coinId <= 0 || $creditAmount <= 0) {
                return;
            }
            //暂时关闭佣金入账扣积分
            return;
            $ok = $this->doDeduct($uid, $coinId, $creditAmount, true, self::WATER_TYPE_DEDUCT, '佣金入账扣积分');
            if (!$ok) {
                Log::warning('佣金入账扣积分跳过：可扣积分不足或账户不存在', ['uid' => $uid, 'amount' => $creditAmount]);
            }
        } catch (\Throwable $e) {
            Log::error('佣金入账扣积分异常', ['uid' => $uid, 'amount' => $creditAmount, 'err' => $e->getMessage()]);
        }
    }

    /**
     * 积分兑换扣减函数
     *
     * 使用条件：
     *  - 仅扣未到期冻结之外的可用积分（不扣冻结 d_amount）；
     *  - 冻结明细仅作为计算可用兑换积分的时间维度依据，兑换成功不释放任何冻结记录；
     *  - 调用前建议业务方先用 getAvailable($uid) 预校验可用积分充足；
     *  - 可用积分不足时返回 false，兑换业务据此拒绝兑换。
     * 调用方法：兑换商品业务在确认扣减环节调用 `(new PointDeductService())->deductForExchange($uid, $amount)`，
     * 成功后按兑换流程继续（生成兑换记录/发货等）。
     *
     * @param int $uid 用户id
     * @param float $amount 需扣减积分数
     * @return bool 是否扣减成功
     */
    public function deductForExchange(int $uid, float $amount): bool
    {
        $coinId = $this->getDeductCoinId();
        if ($coinId <= 0 || $amount <= 0) {
            return false;
        }
        $available = $this->getAvailable($uid, $coinId);
        if ($available < $amount) {
            Log::warning('积分兑换扣减失败：可用积分不足', ['uid' => $uid, 'need' => $amount, 'available' => $available]);
            return false;
        }
        try {
            return $this->doDeduct($uid, $coinId, $amount, false, self::WATER_TYPE_EXCHANGE, '积分兑换扣减');
        } catch (\Throwable $e) {
            Log::error('积分兑换扣减异常', ['uid' => $uid, 'amount' => $amount, 'err' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 可用积分 = 账户可用余额 amount - 未到期冻结积分和
     * （冻结明细仅作时间维度判断依据，按 freeze_until 判定，不依赖 released 状态，也不释放）
     * @param int $uid 用户id
     * @param int|null $coinId 币种id（缺省取配置）
     * @return float
     */
    public function getAvailable(int $uid, ?int $coinId = null): float
    {
        $coinId = $coinId ?? $this->getDeductCoinId();
        if ($coinId <= 0) {
            return 0.0;
        }
        $account = (new UserAccount())->where(['uid' => $uid, 'coin_id' => $coinId])->field('amount')->find();
        $amount = $account ? (float)$account['amount'] : 0.0;

        $now = msectime();
        $frozen = (new UserPointFreeze())
            ->where(['uid' => $uid, 'coin_id' => $coinId])
            ->where('freeze_until', '>', $now)
            ->sum('amount');

        return max($amount - (float)$frozen, 0.0);
    }

    /**
     * 写入积分获得冻结明细（由积分发放方调用）
     * @param int $uid 用户id
     * @param int $coinId 币种id
     * @param float $amount 冻结积分数
     * @param int $fromId 来源id（如活动订单id）
     * @param string $type 来源类型（如 mall_activity）
     * @return void
     */
    public function writeFreezeRecord(int $uid, int $coinId, float $amount, int $fromId, string $type = UserPointFreeze::TYPE_MALL_ACTIVITY): void
    {
        if ($amount <= 0) {
            return;
        }
        $freezeMonths = max($this->getFreezeMonths(), 0);
        $freezeUntil = msectime() + $freezeMonths * 30 * 24 * 3600 * 1000;
        (new UserPointFreeze())->insertAuto([
            'uid' => $uid,
            'coin_id' => $coinId,
            'amount' => $amount,
            'freeze_until' => $freezeUntil,
            'from_id' => $fromId,
            'type' => $type,
            'create_time' => msectime(),
        ]);
    }

    /**
     * 将旧积分流水同步生成对应的冻结记录（一次性迁移，使历史积分也遵循新的冻结使用规则）
     *
     * 规则：
     *  1) 仅同步"积分获得"流水（class=0 且 amount>0）；
     *  2) 冻结记录 create_time 与原始流水 create_time 保持一致；
     *  3) 冻结到期时间 = 原始流水时间 + 冻结月数（默认3个月，取配置 point_freeze_months）；
     *  4) 冻结来源类型(type) 与原始流水 type_code 保持一致；
     *  5) 仅写入冻结明细，积分余额不做任何变动；
     *  6) 幂等：以 (uid, coin_id, from_id=原始流水id) 判重，重复执行安全。
     *
     * 注意：from_id 在本同步场景下存放原始流水记录的 id，以便幂等去重与溯源。
     *
     * @param int|null $uid 限定用户（null 则全量扫描），便于分批/单用户迁移
     * @param int $pageSize 每批处理条数（游标翻页，避免大表内存溢出）
     * @return int 本次新增冻结记录条数
     */
    public function syncFreezeFromWaters(?int $uid = null, int $pageSize = 500): int
    {
        $coinId = $this->getDeductCoinId();
        if ($coinId <= 0) {
            return 0;
        }
        $coin = (new SystemCoin())->where('id', $coinId)->field('name_en')->find();
        if (empty($coin)) {
            return 0;
        }
        $suffix = '_' . $coin['name_en'];

        $freezeMonths = max($this->getFreezeMonths(), 0);
        $monthMs = $freezeMonths * 30 * 24 * 3600 * 1000;

        $waterModel = (new FinanceWater())->setSuffix($suffix);
        $waterTable = $waterModel->getTable();
        $freezeModel = new UserPointFreeze();

        $lastId = 0;
        $total = 0;
        do {
            // 注意：直接用 Db::table 读取原始流水，避免模型 TimestampModel 对 create_time 的 DateTime 自动转换
            // （否则 (int)$w['create_time'] 会拿到格式化后的年份而非真实毫秒时间戳）。
            $rows = Db::table($waterTable)
                ->where('id', '>', $lastId)
                ->where('class', 0)
                ->where('amount', '>', 0)
                ->whereNull('del_time')
                ->order('id', 'asc')
                ->limit($pageSize);
            if ($uid !== null) {
                $rows->where('uid', $uid);
            }
            $rows = $rows->select();
            if (empty($rows)) {
                break;
            }
            foreach ($rows as $w) {
                $lastId = (int)$w['id'];
                $wid = (int)$w['from_id'];
                $wUid = (int)$w['uid'];
                $wTime = (int)$w['create_time'];
                $wAmount = (float)$w['amount'];
                if ($wAmount <= 0) {
                    continue;
                }
                // 幂等：同一流水来源已生成过冻结记录则跳过
                $exist = $freezeModel->where([
                    'uid' => $wUid,
                    'coin_id' => $coinId,
                    'from_id' => $wid,
                ])->find();
                if (!empty($exist)) {
                    continue;
                }
                $freezeModel->insertAuto([
                    'uid' => $wUid,
                    'coin_id' => $coinId,
                    'amount' => $wAmount,
                    'freeze_until' => $wTime + $monthMs,
                    'from_id' => $wid,
                    'type' => (string)$w['type_code'],
                    'create_time' => $wTime,
                ]);
                $total++;
            }
        } while (count($rows) >= $pageSize);

        return $total;
    }

    /**
     * 实际扣减（仅扣可用余额 amount，行锁 + 事务）
     * @param int $uid
     * @param int $coinId
     * @param float $need 需扣减额度
     * @param bool $allowPartial 是否允许部分扣减（佣金入账=true，扣完即止；兑换=false，足额才扣，不足整体拒绝）
     * @param string $typeCode 流水类型码
     * @param string $about 流水备注
     * @return bool
     */
    private function doDeduct(int $uid, int $coinId, float $need, bool $allowPartial, string $typeCode, string $about): bool
    {
        try {
            return Db::transaction(function () use ($uid, $coinId, $need, $allowPartial, $typeCode, $about) {
                $account = (new UserAccount())->where(['uid' => $uid, 'coin_id' => $coinId])->lock(true)->find();
                if (empty($account)) {
                    return false;
                }
                $available = (float)$account['amount'];

                // 兑换场景（不允许部分扣减）：可用积分不足则整体拒绝，不做任何扣减
                if (!$allowPartial && $available < $need) {
                    return false;
                }

                $deduct = min($available, $need);
                if ($deduct <= 0) {
                    return false;
                }

                (new UserAccount())->where(['uid' => $uid, 'coin_id' => $coinId])
                    ->save(['amount' => Db::raw('amount - ' . number_format($deduct, 6, '.', ''))]);

                $this->writeWater($uid, $coinId, $deduct, $typeCode, $about);

                return true;
            });
        } catch (\Throwable $e) {
            Log::error('积分扣减失败', ['uid' => $uid, 'coin_id' => $coinId, 'need' => $need, 'err' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 写余额流水（可用 class=0）
     * @param int $uid
     * @param int $coinId
     * @param float $amount 扣减的可用积分数
     * @param string $typeCode
     * @param string $about
     * @return void
     */
    private function writeWater(int $uid, int $coinId, float $amount, string $typeCode, string $about): void
    {
        $coin = (new SystemCoin())->where('id', $coinId)->field('name_en, places')->find();
        if (empty($coin) || $amount <= 0) {
            return;
        }
        $suffix = '_' . $coin['name_en'];
        $username = (new Users())->where('id', $uid)->value('username') ?: '';
        $now = msectime();

        $account = (new UserAccount())->where(['uid' => $uid, 'coin_id' => $coinId])->find();
        $balance = $account ? (float)$account['amount'] : 0.0;

        (new FinanceWater())->setSuffix($suffix)->insertAuto([
            'uid' => $uid,
            'username' => $username,
            'type_code' => $typeCode,
            'from_id' => 0,
            'from_uid' => 0,
            'from_name' => '',
            'is_fee' => 0,
            'about' => $about,
            'class' => 0,
            'amount' => '-' . number_format($amount, (int)$coin['places'], '.', ''),
            'balance' => $balance,
            'create_time' => $now,
        ]);
    }
}
