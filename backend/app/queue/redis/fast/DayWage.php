<?php


namespace app\queue\redis\fast;

use app\common\model\Users;
use app\common\model\user\UserRelation;
use app\common\model\user\UserTotal;
use app\common\model\finance\FinanceEarnings;
use app\common\model\system\SystemCoin;
use app\common\service\BonusService;
use think\facade\Db;

class DayWage
{
    // 奖金类别常量
    const BONUS_CLASS_INCUBATE = 7; // 帮扶佣金：仅直推下级中业绩排名前 N 位可获（N 可配，默认 4）
    const BONUS_CLASS_MANAGE = 3;   // 老板佣金

    // 派生结算来源奖类别（推广佣金/增量佣金）
    const SOURCE_CLASSES = [1, 2];

    // 帮扶佣金“业绩排名前 N 位”的默认 N（可被 sysConfig('bonus').incubate_rank_n 覆盖）
    const DEFAULT_INCUBATE_RANK_N = 4;

    // 封顶烧伤查询模型（惰性初始化）
    private $userTotalModel = null;

    /**
     * 周期奖金结算（帮扶佣金/老板佣金）
     *
     * 单一职责：每次执行仅查询并处理“未结算过”的推广佣金(class=1)/增量佣金(class=2)记录。
     * - 结算周期（小时/日/周）由调用处（TimeQueue）控制触发频率，本函数不做任何时间判断。
     * - 防重复完全依赖 finance_earnings.settle_status 行级标记：事务内锁定未结算行并即时置位，
     *   即便调用处重复触发，也不会对同一来源重复发放。
     *
     * @return void
     */
    public function startWage(): void
    {
        // 0. 崩溃补偿：补齐上一次结算中残留的“待入账”老板佣金（active=0），幂等可重复调用
        $this->creditPendingManage();

        // 1. 事务内锁定并标记未结算的来源记录（class 1/2），返回被本次纳入结算的行
        $rows = $this->lockUnsettledSource();
        if (empty($rows)) {
            return;
        }

        // 2. 按获奖者 uid 聚合基数（推广佣金 + 增量佣金之和）
        $baseMap = [];
        foreach ($rows as $r) {
            $uid = (int)$r['uid'];
            $baseMap[$uid] = add($baseMap[$uid] ?? 0, (float)$r['bonus'], 6);
        }

        // 3. 派生结算：帮扶佣金 + 老板佣金
        $bonusService = new BonusService();
        setErrLog('结算帮扶佣金');
        setErrLog(json_encode($baseMap));
        $this->settleIncubateBonus($bonusService, $baseMap);
        setErrLog('结算老板佣金');
        $this->settleManageBonus($bonusService, $baseMap);
    }

    /**
     * 锁定并标记未结算的来源记录（防重复核心）
     *
     * 事务内 SELECT ... FOR UPDATE 锁定 class∈(1,2) 且 settle_status=0 且已入账(active=1) 的行，
     * 立即置 settle_status=1、写 settle_time；提交后其它并发触发将读不到这些行，从根本杜绝重复结算。
     * 口径说明：finish 为入账时已按礼包等级烧伤计算后的实际入账金额（烧伤前移至奖金生成时完成，
     * 见 CheckBonus::sendBonus），故老板/帮扶佣金基数采用烧伤后金额，与确认口径一致。
     *
     * @return array 被本次纳入结算的来源行 [['uid'=>, 'bonus'=>], ...]
     */
    private function lockUnsettledSource(): array
    {
        $rows = [];
        Db::transaction(function () use (&$rows) {
            $list = (new FinanceEarnings())
                ->where('class', 'in', self::SOURCE_CLASSES)
                ->where('active', 1)
                ->where('settle_status', 0)
                ->lock(true) // SELECT ... FOR UPDATE
                ->field('id, uid, finish as bonus')
                ->select();
            $rows = $list ? $list->toArray() : [];
            if (empty($rows)) {
                return;
            }
            $ids = array_column($rows, 'id');
            (new FinanceEarnings())->where('id', 'in', $ids)->update([
                'settle_status' => 1,
                'settle_time' => msectime(),
            ]);
        });
        return $rows;
    }

    /**
     * 帮扶佣金结算
     * 发放条件：仅当某位被推荐分销员(直推下级)的团队业绩(re_team_amount)排名
     * 位于该来源用户直推团队的前 N 位时，方可参与分配帮扶佣金奖池。
     * N = sysConfig('bonus').incubate_rank_n，可配置，默认 4。
     * 准入门槛：直推下级必须为老板(level_v>=2)，非老板不予发放。
     * 边界规则：第 N 位团队业绩并列时，按“最早晋升老板”优先（user_upgrade 表取最早 create_time），
     *           晋升时间毫秒级，不存在相同概率，先晋升者占名额。
     * 仍保留 incubate_min 作为可选团队业绩底线门槛（默认 0 表示不限制）。
     * 分配规则：进入名单的下级按人数平分奖池（奖池 = 基数 × incubate_per），每份金额相同。
     *
     * @param BonusService $bonusService
     * @param array $baseMap [uid => 基数金额]
     */
    private function settleIncubateBonus(BonusService $bonusService, array $baseMap): void
    {
        $sysConfig = sysConfig('bonus');
        $incubatePer = ($sysConfig['incubate_per'] ?? 0) / 100;
        if ($incubatePer <= 0) {
            setErrLog('结算帮扶佣金：incubate_per 配置错误，不予发放');
            return;
        }
        $incubateMin = (float)($sysConfig['incubate_min'] ?? 0);
        // 排名前 N 位阈值，可配置，默认 4（<=0 时按默认 4 处理，避免误配导致全部落空）
        $incubateRankN = (int)($sysConfig['incubate_rank_n'] ?? self::DEFAULT_INCUBATE_RANK_N);
        if ($incubateRankN <= 0) {
            setErrLog('结算帮扶佣金：incubate_rank_n 配置错误，不予发放');
            $incubateRankN = self::DEFAULT_INCUBATE_RANK_N;
        }

        foreach ($baseMap as $sourceUid => $sourceBonus) {
            if ($sourceBonus <= 0) {
                setErrLog('结算帮扶佣金：来源用户 ' . $sourceUid . ' 基数金额 ' . $sourceBonus . ' 不合法，不予发放');
                continue;
            }
            // 来源用户（获奖者来源上级）名称，用于写入可溯源的 from_name
            $sourceName = (new Users())->where('id', $sourceUid)->value('username') ?: '';
            // 取团队业绩排名前 N 位的直推下级（条件判断核心：仅前 N 位且为老板级有资格）
            $childrenArr = $this->fetchTopRankedChildren((int)$sourceUid, $incubateMin, $incubateRankN);
            setErrLog('结算帮扶佣金：来源用户 ' . $sourceUid . ' 直推下级团队业绩排名前 ' . $incubateRankN . ' 位为：' . json_encode($childrenArr));
            if (empty($childrenArr)) {
                setErrLog('结算帮扶佣金：来源用户 ' . $sourceUid . ' 直推下级团队业绩排名前 ' . $incubateRankN . ' 位为空，不予发放_' . $incubateMin . '|' . $incubateRankN);
                continue;
            }

            // 按人数平分奖池：每份 = round(奖池 / 人数, 2)，所有人金额相同
            $pool = round(mul($sourceBonus, $incubatePer, 2), 2);
            $headCount = count($childrenArr);
            $per = $pool > 0 ? round($pool / $headCount, 2) : 0;
            if ($per <= 0) {
                setErrLog('结算帮扶佣金：来源用户 ' . $sourceUid . ' 每份帮扶佣金 ' . $per . ' 不合法，不予发放');
                continue;
            }

            foreach ($childrenArr as $child) {
                $bonus = $per; // 每份相同
                // other 公式：基数 × 帮扶佣金百分比 / 平分人数（per 为每份金额，不应用于公式）
                $formula = floatval($sourceBonus) . '×' . $incubatePer . '/' . $headCount;
                $this->sendDerivedBonus($bonusService, [
                    'uid' => $child['id'],
                    'username' => $child['username'],
                    'class' => self::BONUS_CLASS_INCUBATE,
                    'bonus' => $bonus,
                    'money' => $sourceBonus,
                    'per' => $incubatePer,
                    'formula' => $formula,
                    'about' => '帮扶佣金',
                    'from_uid' => $sourceUid,
                    'from_name' => $sourceName,
                ]);
            }
        }
    }

    /**
     * 计算某来源用户直推下级中“团队业绩(re_team_amount)排名前 N 位”的名单（帮扶佣金资格判定）。
     *
     * 排名计算逻辑：
     *  1. 取该来源用户所有“老板(level_v>=2) 且 re_team_amount >= incubate_min(可选底线)”的直推下级；
     *  2. 按 re_team_amount 降序排序；
     *  3. 取前 N 位；第 N 位存在团队业绩并列时，按“最早晋升老板”优先：
     *     查 user_upgrade(type=1, hlevel>=2) 取每人最早 create_time（毫秒级），先晋升者占名额，后晋升者淘汰。
     * 注：老板级别(level>=2)为硬性准入门槛，非老板即便团队业绩排名靠前也不予发放。
     *
     * @param int $sourceUid    来源用户 uid（其推广佣金/增量佣金基数产生了帮扶佣金奖池）
     * @param float $incubateMin 直推下级团队业绩底线门槛（0 表示不限制）
     * @param int $topN         取前 N 位（>=1）
     * @return array 前 N 位名单 [['id','username','re_team_amount'], ...]
     */
    private function fetchTopRankedChildren(int $sourceUid, float $incubateMin, int $topN): array
    {
        if ($topN <= 0) {
            return [];
        }
        $children = (new UserRelation())
            ->alias('ur')
            ->join(['users' => 'u'], 'u.id = ur.uid')
            ->join(['user_total' => 'ut'], 'ut.uid = ur.uid')
            ->where('ur.referral_id', $sourceUid)
            //->where('u.active', 1)
            ->where('u.level_v', '>=', 2) // 仅老板(level_v>=2)有资格获得帮扶佣金，非老板不予发放
            ->where('ut.re_team_amount', '>=', $incubateMin)
            ->field('u.id, u.username, ut.re_team_amount')
            ->order('ut.re_team_amount', 'desc')
            ->select();
        if (empty($children)) {
            return [];
        }
        $childrenArr = $children->toArray();
        setErrLog('fetchTopRankedChildren:' . json_encode($childrenArr));

        if (count($childrenArr) <= $topN) {
            return $childrenArr;
        }

        // 第 N 位存在团队业绩并列时，按“最早晋升老板”优先
        $threshold = (float)($childrenArr[$topN - 1]['re_team_amount'] ?? 0);
        // 候选并列组：团队业绩 == 阈值的全部人员（含已确定在前 N-1 位中、业绩即等于阈值的）
        $tieUids = [];
        $ranked = [];
        foreach ($childrenArr as $child) {
            if ((float)($child['re_team_amount'] ?? 0) > $threshold) {
                $ranked[] = $child; // 业绩严格高于阈值，直接入选
            } elseif ((float)($child['re_team_amount'] ?? 0) == $threshold) {
                $tieUids[] = (int)$child['id']; // 并列候选，待按晋升时间裁决
            }
        }

        // 批量查询并列候选的最早晋升老板时间（user_upgrade: type=1 用户级别, hlevel>=2 晋升为老板）
        $upgradeTimeMap = [];
        if (!empty($tieUids)) {
            $upgrades = (new \app\common\model\user\UserUpgrade())
                ->where('uid', 'in', $tieUids)
                ->where('type', 1)
                ->where('hlevel', '>=', 2)
                ->field('uid, MIN(create_time) as first_upgrade_time')
                ->group('uid')
                ->select();
            if (!empty($upgrades)) {
                foreach ($upgrades->toArray() as $up) {
                    $upgradeTimeMap[(int)$up['uid']] = (int)$up['first_upgrade_time'];
                }
            }
        }
        // 存量/后台手动改级导致无晋升记录者：已凭 level_v>=2 准入为老板，不应因记录缺失被惩罚，
        // 视为“晋升时间未知”并优待（按 0 处理，优先于有明确记录者），同时记录日志便于排查补齐。
        $missingUpgradeUids = [];
        foreach ($tieUids as $uid) {
            if (!isset($upgradeTimeMap[$uid])) {
                $upgradeTimeMap[$uid] = 0;
                $missingUpgradeUids[] = $uid;
            }
        }
        if (!empty($missingUpgradeUids)) {
            setErrLog('帮扶佣金晋升记录缺失(已按最早处理)：' . json_encode($missingUpgradeUids));
        }

        // 取并列候选原始顺序（re_team_amount 降序已在 SQL 中保证），按晋升时间升序排序
        $tieCandidates = [];
        foreach ($childrenArr as $child) {
            if ((float)($child['re_team_amount'] ?? 0) == $threshold) {
                $tieCandidates[] = $child;
            }
        }
        usort($tieCandidates, function ($a, $b) use ($upgradeTimeMap) {
            $ta = $upgradeTimeMap[(int)$a['id']] ?? 0;
            $tb = $upgradeTimeMap[(int)$b['id']] ?? 0;
            return $ta <=> $tb;
        });

        // 补足至 N 位：已入选的 + 按晋升时间优先的并列者
        $need = $topN - count($ranked);
        for ($i = 0; $i < $need && $i < count($tieCandidates); $i++) {
            $ranked[] = $tieCandidates[$i];
        }
        return $ranked;
    }

    /**
     * 老板佣金结算
     * 基数 = 被推荐用户（获奖者）的推广佣金+增量佣金之和 × manage_per
     * 发放对象 = 该被推荐用户的直推上级，且严格校验上级必须为老板(level>=2)，非老板级一律不予发放。
     *
     * @param BonusService $bonusService
     * @param array $baseMap [uid => 基数金额]
     */
    /**
     * 老板佣金结算（统一一次性发放改造）
     *
     * 基数 = 被推荐用户（获奖者）的推广佣金+增量佣金之和 × manage_per
     * 发放对象 = 该被推荐用户的直推上级，且严格校验上级必须为老板(level>=2)，非老板级一律不予发放。
     *
     * 流程：① 收集派生奖金 descriptor（不立即入账）→ ② 批量生成 finance_earnings（active=0）
     *      → ③ 按获奖用户(uid)聚合，每用户仅执行一次入账（creditUserManageBatch）。
     * 单条异常仅记日志不中断，其余用户不受影响。
     *
     * @param BonusService $bonusService
     * @param array $baseMap [uid => 基数金额]
     */
    public function settleManageBonus(BonusService $bonusService, array $baseMap): void
    {
        $sysConfig = sysConfig('bonus');
        $managePer = ($sysConfig['manage_per'] ?? 0) / 100;
        if ($managePer <= 0) {
            return;
        }

        // 第一步：收集老板佣金 descriptor（资格校验/上级校验保持原样，仅不再即时入账）
        $pending = [];
        foreach ($baseMap as $sourceUid => $sourceBonus) {
            if ($sourceBonus <= 0) {
                setErrLog('结算老板佣金：来源用户 ' . $sourceUid . ' 基数金额 ' . $sourceBonus . ' 不合法，不予发放');
                continue;
            }
            // 来源用户（被推荐用户）名称，用于写入可溯源的 from_name
            $sourceName = (new Users())->where('id', $sourceUid)->value('username') ?: '';
            // 取被推荐用户的直推上级
            $referralId = (new UserRelation())->where('uid', $sourceUid)->value('referral_id');
            if (empty($referralId)) {
                setErrLog('结算老板佣金：来源用户 ' . $sourceUid . ' 直推上级不存在，不予发放');
                continue;
            }
            // 获奖用户（直推上级）须为老板(level_v>=2)，否则不予发放
            $boss = (new Users())->where('id', $referralId)->where('level_v', '>=', 2)
                ->field('id,username')->find();
            if (empty($boss)) {
                setErrLog('结算老板佣金：来源用户 ' . $sourceUid . ' 直推上级 ' . $referralId . ' 非老板，不予发放');
                continue;
            }
            $bonus = mul($sourceBonus, $managePer, 2);
            if ($bonus <= 0) {
                setErrLog('结算老板佣金：来源用户 ' . $sourceUid . ' 直推上级 ' . $referralId . ' 佣金 ' . $bonus . ' 不合法，不予发放');
                continue;
            }
            $pending[] = [
                'uid' => $boss['id'],
                'username' => $boss['username'],
                'class' => self::BONUS_CLASS_MANAGE,
                'amount' => $bonus,
                'other' => floatval($sourceBonus) . '×' . $managePer,
                'about' => '老板佣金',
                'from_uid' => $sourceUid,
                'from_name' => $sourceName,
                'coin_id' => 1,
            ];
        }

        if (empty($pending)) {
            return;
        }

        // 第二步：批量生成待入账记录（active=0，不立即入账）
        $earningsRows = $bonusService->createPendingEarnings($pending);
        if (empty($earningsRows)) {
            setErrLog('结算老板佣金：批量生成待入账记录失败');
            return;
        }

        // 第三步：按用户维度汇总，每用户仅执行一次入账
        $byUser = [];
        foreach ($earningsRows as $row) {
            $byUser[$row['uid']][] = $row;
        }
        foreach ($byUser as $uid => $records) {
            try {
                $re = $bonusService->creditUserManageBatch((int)$uid, $records);
                if (!$re) {
                    setErrLog('结算老板佣金：用户 ' . $uid . ' 批量入账失败');
                }
            } catch (\Throwable $e) {
                setErrLog('结算老板佣金：用户 ' . $uid . ' 批量入账异常：' . $e->getMessage());
            }
        }
    }

    /**
     * 崩溃补偿：将残留的“待入账”老板佣金（class=3 且 active=0）补齐入账。
     *
     * 仅在单用户事务内全量入账（active 由 0 置 1），天然幂等，可安全重复调用。
     * 场景：上次 settleManageBonus 在批量生成记录(active=0)后、按用户入账完成前进程崩溃，
     * 导致部分记录处于“已产生未入账”态；本方法在每次 startWage 开头扫描并补齐。
     * @return void
     */
    public function creditPendingManage(): void
    {
        $pending = (new FinanceEarnings())
            ->where('class', self::BONUS_CLASS_MANAGE)
            ->where('active', 0)
            ->field('id, uid, class, amount, other, about, from_uid, from_name, coin_id')
            ->select();
        if (empty($pending)) {
            return;
        }
        $byUser = [];
        foreach ($pending as $rec) {
            $rec = $rec->toArray();
            $byUser[$rec['uid']][] = $rec;
        }
        $bonusService = new BonusService();
        foreach ($byUser as $uid => $records) {
            try {
                $re = $bonusService->creditUserManageBatch((int)$uid, $records);
                if (!$re) {
                    setErrLog('老板佣金补偿入账失败 uid=' . $uid);
                }
            } catch (\Throwable $e) {
                setErrLog('老板佣金补偿入账异常 uid=' . $uid . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * 计算封顶烧伤数额（与 CheckBonus::getTopFire 逻辑保持一致）
     * @param int $uid 用户ID
     * @param float $bonus 奖金金额
     * @return float
     */
    private function getTopFire(int $uid, float $bonus): float
    {
        // limit_bei=0 时跳过封顶计算
        $sysConfig = sysConfig('bonus');
        $limitBei = $sysConfig['limit_bei'] ?? 1;
        if ($limitBei <= 0) {
            return 0;
        }

        if ($this->userTotalModel === null) {
            $this->userTotalModel = new UserTotal();
        }
        $userTotal = $this->userTotalModel->where('uid', $uid)->find();
        if (empty($userTotal)) {
            setErrLog("紧急错误：封顶数据不存在_{$uid}");
            return 0;
        }

        $allBonus = $bonus + $userTotal['has_bonus_limit'];
        if ($allBonus <= $userTotal['bonus_limit']) {
            return 0;
        }

        return $allBonus - $userTotal['bonus_limit'];
    }

    /**
     * 派生奖金写入（统一封装，单条失败仅记日志不中断）
     * @param BonusService $bonusService
     * @param array $data
     */
    private function sendDerivedBonus(BonusService $bonusService, array $data): void
    {
        $bonus = $data['bonus'];
        if ($bonus <= 0) {
            return;
        }

        // 计算封顶烧伤（可手动指定 top_fire），与 CheckBonus::sendBonus 的 other/top_fire 写入逻辑保持一致
        $topFire = isset($data['top_fire']) ? $data['top_fire'] : $this->getTopFire($data['uid'], $bonus);
        // other 记录算法公式：优先使用调用方显式传入的 formula（如帮扶佣金=基数×百分比/人数），
        // 否则沿用通用公式 money×per
        if (isset($data['formula'])) {
            $other = $data['formula'] . ($topFire > 0 ? '-' . $topFire : '');
        } else {
            $other = floatval($data['money']) . '×' . $data['per'] . ($topFire > 0 ? '-' . $topFire : '');
        }

        $payload = [
            'uid' => $data['uid'],
            'username' => $data['username'],
            'class' => $data['class'],
            'bonus' => $bonus,
            'other' => $other,
            'about' => $data['about'],
            'from_uid' => $data['from_uid'] ?? null,
            'from_name' => $data['from_name'] ?? null,
            'top_fire' => $topFire,
            'coin_id' => 1,
            'active' => 1,
        ];
        $re = $bonusService->entryBonus($payload);
        if (!$re) {
            setErrLog('周期结算失败_' . ($data['about'] ?? '') . '_' . $data['uid'] . '_' . $bonus);
        }
    }

    /**
     * 还原提前结算的周期奖金（帮扶佣金/老板佣金），恢复至结算前状态。
     *
     * 定位口径：以“来源记录”（finance_earnings.class∈(1,2) 且 settle_status=1）的 settle_time 为锚点，
     * 支持两种方式：
     *  - 传入 $startTime/$endTime（毫秒时间戳）：结算发生在该时间窗内的来源记录即视为本次提前结算；
     *  - 不传：默认还原“最近一次结算批次”（settle_time 最大的那批），派生记录按
     *    create_time ≥ 该 settle_time 且 from_uid ∈ 该批来源 uid 集合双重校验，避免误伤历史正常结算。
     *
     * 还原动作（单事务，任一环节失败整体回滚）：
     *  1. 派生奖金记录还原（按类别分流）：
     *     - 帮扶佣金(class=7)：保持原逐笔回滚——按资金流水分表 from_id=奖金记录id 反查入账流水（主账户+复销账户）逐笔等额扣回；
     *     - 老板佣金(class=3)：按用户批量回滚——依据持久化的 main_amount/repurchase_amount 对该用户一次性扣回主账户与复销账户余额；
     *     - 二者均反向冲减 user_total(income/income_today/has_bonus_limit) 与 user_income/user_income_total 统计；
     *     - 记录置 active=3 并写 rollback_amount/rollback_time，保留审计；
     *  2. 回补入账时旁路扣减的积分（结算时间窗内 type_code=pointDeduct 的积分流水）；
     *  3. 来源记录恢复 settle_status=0、settle_time=NULL——到正常结算时点将可被再次结算。
     *
     * @param int $startTime 结算发生窗口起点（毫秒时间戳），0 表示不限定（走最近一批）
     * @param int $endTime   结算发生窗口终点（毫秒时间戳），0 表示不限定（走最近一批）
     * @param bool $dryRun   仅预览不落库（默认 false 实际执行）
     * @return array 统计结果（code=1 成功 / 0 无可还原）
     */
    public function rollbackWage(int $startTime = 0, int $endTime = 0, bool $dryRun = false): array
    {
        // 1. 定位本次提前结算的来源记录（class 1/2 且已标记结算）
        $sourceQuery = (new FinanceEarnings())
            ->where('class', 'in', self::SOURCE_CLASSES)
            ->where('settle_status', 1);
        $minTime = $startTime;
        $maxTime = $endTime;
        if ($startTime > 0 && $endTime > 0) {
            $sourceQuery->whereBetween('settle_time', [$startTime, $endTime]);
        } else {
            $maxSettleTime = (int)(new FinanceEarnings())
                ->where('class', 'in', self::SOURCE_CLASSES)
                ->where('settle_status', 1)
                ->max('settle_time');
            if ($maxSettleTime <= 0) {
                setErrLog('周期结算还原：未找到已结算的来源记录');
                return ['code' => 0, 'msg' => '未找到已结算的来源记录（settle_status=1）', 'source_count' => 0, 'derived_count' => 0];
            }
            $sourceQuery->where('settle_time', $maxSettleTime);
            $minTime = $maxSettleTime;
            $maxTime = $maxSettleTime + 3600 * 1000; // 派生记录必然晚于来源结算，放宽 1 小时容差
        }
        $sourceList = $sourceQuery->field('id, uid')->select();
        $sourceList = $sourceList ? $sourceList->toArray() : [];
        if (empty($sourceList)) {
            setErrLog('周期结算还原：窗口内未找到已结算的来源记录 ' . $minTime . '~' . $maxTime);
            return ['code' => 0, 'msg' => '窗口内未找到已结算的来源记录', 'source_count' => 0, 'derived_count' => 0];
        }
        $sourceIds = array_column($sourceList, 'id');
        $sourceUids = array_values(array_unique(array_map('intval', array_column($sourceList, 'uid'))));

        // 2. 定位该批派生奖金记录（帮扶 class=7 / 老板 class=3），按时间窗 + 来源 uid 集合双重校验
        $derivedList = (new FinanceEarnings())
            ->where('class', 'in', [self::BONUS_CLASS_INCUBATE, self::BONUS_CLASS_MANAGE])
            ->where('create_time', 'between', [$minTime, $maxTime])
            ->where('from_uid', 'in', $sourceUids)
            ->field('id, uid, class, coin_id, finish, active, about, main_amount, repurchase_amount')
            ->select();
        $derivedList = $derivedList ? $derivedList->toArray() : [];
        $derivedIds = array_column($derivedList, 'id');

        $result = [
            'code' => 1,
            'msg' => '',
            'window' => [$minTime, $maxTime],
            'source_count' => count($sourceList),
            'source_ids' => $sourceIds,
            'source_uids' => $sourceUids,
            'derived_count' => count($derivedList),
            'derived_ids' => $derivedIds,
            'rollback_bonus_total' => 0.0,
            'deduct_credit_total' => 0.0,
        ];
        setErrLog('周期结算还原-定位结果: ' . json_encode($result));

        if (empty($derivedList)) {
            $result['code'] = 0;
            $result['msg'] = '未找到对应派生奖金记录（帮扶/老板佣金），无可还原';
            return $result;
        }
        if ($dryRun) {
            $result['msg'] = 'dry-run 预览，未执行任何变更';
            return $result;
        }

        // 3. 事务内执行还原
        $rollbackBonusTotal = 0.0;
        $deductCreditTotal = 0.0;
        try {
            Db::transaction(function () use (
                $derivedList, $sourceIds, $derivedIds, $minTime, $maxTime,
                &$rollbackBonusTotal, &$deductCreditTotal
            ) {
                $bonusService = new BonusService();
                // 按类别分流：帮扶佣金(class=7)保持原逐笔回滚；老板佣金(class=3)按用户批量回滚
                $class3ByUser = [];
                $class3Legacy = []; // 旧路径(entryBonus 逐笔)入账、未写拆分金额的老板佣金记录
                $class7List = [];
                foreach ($derivedList as $earn) {
                    if ((int)$earn['class'] === self::BONUS_CLASS_MANAGE) {
                        // 旧格式行：余额按 from_id=earningsId 逐笔流水入账，未持久化 main_amount/repurchase_amount。
                        // 必须走 rollbackEarnings 按 from_id 反查流水扣回，否则会出现“只冲统计、不扣余额”的账实不符。
                        $isLegacy = ((int)$earn['active'] === 1)
                            && (float)$earn['finish'] > 0
                            && (float)($earn['main_amount'] ?? 0) == 0.0
                            && (float)($earn['repurchase_amount'] ?? 0) == 0.0;
                        if ($isLegacy) {
                            $class3Legacy[] = $earn;
                        } else {
                            $class3ByUser[$earn['uid']][] = $earn;
                        }
                    } else {
                        $class7List[] = $earn;
                    }
                }
                foreach ($class7List as $earn) {
                    try {
                        $rollbackBonusTotal = add($rollbackBonusTotal, $bonusService->rollbackEarnings($earn), 6);
                    } catch (\Throwable $e) {
                        setErrLog('周期结算还原-单条帮扶佣金还原失败 id=' . $earn['id'] . ': ' . $e->getMessage());
                        throw $e;
                    }
                }
                // 旧格式老板佣金：复用原逐笔回滚（按 from_id 反查流水扣回余额 + 冲统计 + 置 active=3）
                foreach ($class3Legacy as $earn) {
                    try {
                        $rollbackBonusTotal = add($rollbackBonusTotal, $bonusService->rollbackEarnings($earn), 6);
                    } catch (\Throwable $e) {
                        setErrLog('周期结算还原-老板佣金(旧格式)还原失败 id=' . $earn['id'] . ': ' . $e->getMessage());
                        throw $e;
                    }
                }
                foreach ($class3ByUser as $uid => $records) {
                    try {
                        $rollbackBonusTotal = add($rollbackBonusTotal, $bonusService->rollbackManageBatch($records), 6);
                    } catch (\Throwable $e) {
                        setErrLog('周期结算还原-老板佣金批量还原失败 uid=' . $uid . ': ' . $e->getMessage());
                        throw $e;
                    }
                }
                // 积分扣减回补（窗口内 pointDeduct 流水）
                $deductCreditTotal = $this->restorePointDeduct(array_column($derivedList, 'uid'), $minTime, $maxTime);
                // 来源记录恢复未结算态（settle_status=0，可被正常时点再次结算）
                (new FinanceEarnings())->where('id', 'in', $sourceIds)->update([
                    'settle_status' => 0,
                    'settle_time' => null,
                ]);
            });
        } catch (\Throwable $e) {
            setErrLog('周期结算还原失败: ' . $e->getMessage());
            return ['code' => 0, 'msg' => '还原失败（已整体回滚）: ' . $e->getMessage()] + $result;
        }

        $result['msg'] = '还原完成';
        $result['rollback_bonus_total'] = (float)$rollbackBonusTotal;
        $result['deduct_credit_total'] = (float)$deductCreditTotal;
        setErrLog('周期结算还原完成: ' . json_encode($result));
        return $result;
    }

    /**
     * 回补入账时旁路扣减的积分（佣金入账扣积分 pointDeduct）
     *
     * 入账时 PointDeductService::deductOnBonusCredit 按“可用积分扣完即止”扣减（可能部分扣），
     * 流水 from_id=0 无法按奖金记录关联，故按结算时间窗 + type_code=pointDeduct 精确回补实际扣减额。
     * 由于 class=1/2 来源记录的入账发生在历史时点，窗口内的 pointDeduct 流水只可能是本次派生结算触发。
     *
     * @param array $uids 获奖用户 uid 集合（派生记录 uid）
     * @param int $minTime 窗口起点（毫秒）
     * @param int $maxTime 窗口终点（毫秒）
     * @return float 回补积分合计
     */
    private function restorePointDeduct(array $uids, int $minTime, int $maxTime): float
    {
        $uids = array_values(array_unique(array_map('intval', $uids)));
        if (empty($uids)) {
            return 0.0;
        }
        $cfg = sysConfig('bonus') ?? [];
        $coinId = (int)($cfg['deduct_coin_id'] ?? 2);
        if ($coinId <= 0) {
            return 0.0;
        }
        $coin = (new SystemCoin())->where('id', $coinId)->field('name_en, places')->find();
        if (empty($coin) || empty($coin['name_en'])) {
            return 0.0;
        }
        $table = 'finance_water_' . $coin['name_en'];
        try {
            $waters = Db::table($table)
                ->where('uid', 'in', $uids)
                ->where('type_code', 'pointDeduct')
                ->where('from_id', 0)
                ->where('class', 0)
                ->where('amount', '<', 0)
                ->whereBetween('create_time', [$minTime, $maxTime])
                ->select();
        } catch (\Throwable $e) {
            // 分表不存在即该币种从未有流水，无 pointDeduct 可回补，跳过不阻断还原
            setErrLog('周期结算还原-积分流水表不存在或查询异常 table=' . $table . ': ' . $e->getMessage());
            return 0.0;
        }

        $places = (int)($coin['places'] ?? 2);
        $total = 0.0;
        foreach ($waters as $w) {
            $amt = abs((float)$w['amount']);
            if ($amt <= 0) {
                continue;
            }
            account((int)$w['uid'])
                ->typeCode('pointDeduct')
                ->coinId($coinId)
                ->fromId(0)
                ->about('周期结算还原-积分回补')
                ->send($amt);
            $total = add($total, $amt, $places);
        }
        return $total;
    }
}
