<?php


namespace app\common\service;

use app\common\exceptions\AppException;
use app\common\model\finance\FinanceBonusRefund;
use app\common\model\finance\FinanceEarnings;
use app\common\model\finance\FinanceEarningsDetail;
use app\common\model\mall\MallOrderGoods;
use app\common\model\mall\MallReturnGoods;
use app\common\model\system\SystemCoin;
use app\common\model\user\UserIncome;
use app\common\model\user\UserIncomeTotal;
use app\common\model\user\UserTotal;
use app\common\model\Users;
use think\facade\Db;

class BonusService
{
    // 模型实例缓存
    private $financeEarningsModel;
    private $financeEarningsDetailModel;
    private $systemCoinModel;
    private $userIncomeModel;
    private $userIncomeTotalModel;
    private $userTotalModel;

    public function __construct()
    {
        $this->financeEarningsModel = new FinanceEarnings();
        $this->financeEarningsDetailModel = new FinanceEarningsDetail();
        $this->systemCoinModel = new SystemCoin();
        $this->userIncomeModel = new UserIncome();
        $this->userIncomeTotalModel = new UserIncomeTotal();
        $this->userTotalModel = new UserTotal();
    }

    /**
     * 统一写入奖金
     * @param array $data 奖金数据
     * @return bool
     * @throws AppException
     */
    public function entryBonus(array $data, ?array $repurchaseConfig = null): bool
    {
        // 1. 参数验证
        $this->validateParams($data);

        // 2. 提取参数并设置默认值
        $params = $this->extractParams($data);

        // 复销扣除动态配置（缺省读取系统配置，禁止硬编码）
        if ($repurchaseConfig === null) {
            $repurchaseConfig = self::getRepurchaseConfig();
        }

        // 3. 处理币种信息
        $coinInfo = $this->systemCoinModel->find($params['coin_id']);
        if (!$coinInfo) {
            setErrLog("温馨提示：奖金入账账户不存在暂不入账:{$params['coin_id']}");
            $params['active'] = 0;
            $places = 2; // 默认保留2位小数
        } else {
            $places = $coinInfo['places'] ?? 2;
        }

        // 4. 计算金额（处理封顶、入账烧伤）
        $calculated = $this->calculateAmount($params, $places);

        // 5. 准备奖金主记录数据
        $earningsData = $this->buildEarningsData($params, $calculated, $places);

        // 佣金入账后需同步扣减的积分额度（旁路，异常不影响入账）
        $deductCredit = 0.0;

        try {
            Db::transaction(function () use ($params, $calculated, $places, $earningsData, $repurchaseConfig, &$deductCredit) {
                // 6. 插入奖金主记录
                $earningsId = $this->financeEarningsModel->insertAuto($earningsData);
                if (!$earningsId) {
                    throw new AppException('添加奖金记录失败');
                }

                // 7. 插入奖金明细（如有）
                $this->insertEarningsDetail($params['earnings_detail'], $earningsId);

                // 8. 处理收益累计及入账（实际金额>0时）
                if ($calculated['finish'] > 0) {
                    // 入账前已入账收益（income - wait_income）作为阶梯复销判断依据，
                    // 避免未入账的锁定奖金提前触发扣复销
                    $utRow = $this->userTotalModel->where('uid', $params['uid'])->field('income, wait_income')->find();
                    $creditedBefore = $utRow ? ((float)$utRow['income'] - (float)$utRow['wait_income']) : 0.0;

                    // 锁定奖金（active=0）记录时计入 wait_income，资金实际入账后再扣减
                    $waitDelta = ($params['active'] == 1) ? 0.0 : $calculated['finish'];
                    $this->updateUserStats($params, $calculated['finish'], $places, $waitDelta);

                    // 立即入账
                    if ($params['active'] == 1) {
                        // 礼包等级烧伤已在奖金生成时（CheckBonus::sendBonus）按 已购礼包PV/本次订单PV 口径
                        // 计算并写入 enter_fire，calculateAmount 已据此扣除，finish 即烧伤后金额；
                        // 此处直接入账，不再重复烧伤（老板/帮扶佣金等不再被动缩水）。
                        $creditBonus = $calculated['finish'];

                        // 阶梯式复销扣除：基于已入账收益判断，扣除部分入账至复销账户
                        $repurchase = self::calcRepurchase($creditedBefore, $creditBonus, $repurchaseConfig);
                        $mainAmount = sub($creditBonus, $repurchase, $places);

                        account($params['uid'])
                            ->typeCode($calculated['type_code'])
                            ->coinId($params['coin_id'])
                            ->fromId($earningsId)
                            ->about($params['about'])
                            ->send($mainAmount);
                        // 复销部分入账至复销账户
                        if ($repurchase > 0) {
                            account($params['uid'])
                                ->typeCode($calculated['type_code'])
                                ->coinId($repurchaseConfig['coin_id'])
                                ->fromId($earningsId)
                                ->about($params['about'] . '-复销')
                                ->send($repurchase);
                        }
                        // 佣金入账余额成功后同步扣减积分（按实际入账余额额度）
                        $deductCredit = (float)$mainAmount;
                    }
                }
            });
        } catch (\Throwable $e) {
            setErrLog($e);
            return false;
        }

        // 佣金入账成功后同步扣减积分（旁路，异常不影响入账结果）
        if ($deductCredit > 0) {
            (new PointDeductService())->deductOnBonusCredit($params['uid'], $deductCredit);
        }

        return true;
    }

    /**
     * 批量生成“待入账”老板佣金记录（active=0，不立即入账）
     *
     * 仅写入 finance_earnings 主记录，金额字段(top_fire/finish/main_amount/repurchase_amount)留待
     * creditUserManageBatch 按用户维度统一计算并一次性入账。单事务内逐条插入以获取自增 id。
     *
     * @param array $items [{uid,username,class,amount,other,about,from_uid,from_name,coin_id}]
     * @return array 带 id 的完整记录数组
     * @throws AppException
     */
    public function createPendingEarnings(array $items): array
    {
        if (empty($items)) {
            return [];
        }
        $now = msectime();
        $rows = [];
        Db::transaction(function () use ($items, $now, &$rows) {
            foreach ($items as $item) {
                $data = [
                    'uid' => (int)$item['uid'],
                    'username' => $item['username'] ?? '',
                    'coin_id' => (int)($item['coin_id'] ?? 1),
                    'class' => (int)($item['class'] ?? 0),
                    'ex_type' => 0,
                    'm_type' => 0,
                    'amount' => (float)($item['amount'] ?? 0),
                    'rate' => 1,
                    'times' => 0,
                    'top_fire' => 0,
                    'enter_fire' => 0,
                    'finish' => 0,
                    'about' => $item['about'] ?? '',
                    'other' => $item['other'] ?? '',
                    'from_id' => null,
                    'from_uid' => isset($item['from_uid']) ? (int)$item['from_uid'] : null,
                    'from_name' => $item['from_name'] ?? null,
                    'active' => 0,
                    'create_time' => $now,
                    'pass_time' => null,
                ];
                $id = $this->financeEarningsModel->insertAuto($data);
                if (!$id) {
                    throw new AppException('批量生成老板佣金记录失败');
                }
                $data['id'] = $id;
                $rows[] = $data;
            }
        });
        return $rows;
    }

    /**
     * 按用户维度一次性入账老板佣金（class=3）
     *
     * 单个事务内：先 FOR UPDATE 锁定 user_total 读取封顶/复销累计基准，再按 id 升序逐笔迭代计算
     * 封顶烧伤 top_fire 与阶梯复销 repurchase（与原 entryBonus 逐笔行为逐位等价），最后对该用户所有
     * 待入账老板佣金仅执行一次余额入账（主账户 + 复销账户）+ 一次统计更新。
     *
     * @param int $uid
     * @param array $records createPendingEarnings 返回、且属于该 uid 的记录集合
     * @return bool
     */
    public function creditUserManageBatch(int $uid, array $records): bool
    {
        if (empty($records)) {
            return true;
        }
        // 按 id 升序，保证与原流程“逐条迭代”的累计顺序一致（老板佣金先于帮扶佣金已在 startWage 中保证）
        usort($records, function ($a, $b) {
            return ($a['id'] ?? 0) <=> ($b['id'] ?? 0);
        });

        $class = (int)($records[0]['class'] ?? 3);
        $coinInfo = $this->systemCoinModel->find(1);
        $places = $coinInfo ? (int)($coinInfo['places'] ?? 2) : 2;
        $repurchaseConfig = self::getRepurchaseConfig();
        $repurchaseCoinId = (int)$repurchaseConfig['coin_id'];

        $typeArr = arrConfig()->getParam('bonus_flow_id') ?? [];
        $typeCode = $typeArr[$class] ?? ('bonus' . $class);

        $sysConfig = sysConfig('bonus');
        $limitBei = $sysConfig['limit_bei'] ?? 1;

        $totalMain = 0.0;
        try {
            Db::transaction(function () use ($uid, $records, $class, $places, $repurchaseConfig, $repurchaseCoinId, $typeCode, $limitBei, &$totalMain) {
                // 锁定用户总表，读取封顶/复销累计基准（修复原并发烧伤竞态）
                $ut = $this->userTotalModel->where('uid', $uid)->lock(true)
                    ->field('income, wait_income, has_bonus_limit, bonus_limit')->find();
                $runIncome = $ut ? ((float)$ut['income'] - (float)$ut['wait_income']) : 0.0;
                $runHasBonusLimit = $ut ? (float)$ut['has_bonus_limit'] : 0.0;
                $bonusLimit = $ut ? (float)$ut['bonus_limit'] : 0.0;

                // 幂等/防并发：仅处理“仍待入账(active=0)”的记录。
                $pendingIds = $this->financeEarningsModel
                    ->where('id', 'in', array_column($records, 'id'))
                    ->where('active', 0)
                    ->column('id');
                if (empty($pendingIds)) {
                    return true;
                }
                $records = array_values(array_filter($records, function ($r) use ($pendingIds) {
                    return in_array((int)$r['id'], $pendingIds, true);
                }));

                $totalFinish = 0.0;
                $totalMain = 0.0;
                $totalRepurchase = 0.0;

                foreach ($records as $rec) {
                    $amount = (float)$rec['amount'];
                    // 封顶烧伤（与 DayWage::getTopFire 等价，使用运行态 has_bonus_limit）
                    $topFire = 0.0;
                    if ($limitBei > 0) {
                        $allBonus = add($amount, $runHasBonusLimit, $places);
                        $topFire = $allBonus <= $bonusLimit ? 0.0 : sub($allBonus, $bonusLimit, $places);
                    }
                    $finish = sub($amount, $topFire, $places);
                    // 阶梯复销
                    $repurchase = self::calcRepurchase($runIncome, $finish, $repurchaseConfig);
                    $main = sub($finish, $repurchase, $places);

                    $other = (string)($rec['other'] ?? '');
                    if ($topFire > 0) {
                        $other .= '-' . (string)$topFire;
                    }

                    // 写回每条记录的终值并置已入账
                    $this->financeEarningsModel->where(['id' => (int)$rec['id']])->save([
                        'top_fire' => $topFire,
                        'finish' => $finish,
                        'main_amount' => $main,
                        'repurchase_amount' => $repurchase,
                        'other' => $other,
                        'active' => 1,
                        'pass_time' => msectime(),
                    ]);

                    // 高精度累加
                    $totalFinish = (float)bcadd((string)$totalFinish, (string)$finish, 6);
                    $totalMain = (float)bcadd((string)$totalMain, (string)$main, 6);
                    $totalRepurchase = (float)bcadd((string)$totalRepurchase, (string)$repurchase, 6);

                    $runHasBonusLimit = (float)bcadd((string)$runHasBonusLimit, (string)$finish, 6);
                    $runIncome = (float)bcadd((string)$runIncome, (string)$finish, 6);
                }

                // 一次性更新用户统计（class=3 聚合）+ 一次性余额入账
                if ($totalFinish > 0) {
                    $this->updateUserStats(['uid' => $uid, 'class' => $class], $totalFinish, $places, 0.0);

                    account($uid)
                        ->typeCode((string)$typeCode)
                        ->coinId(1)
                        ->fromId((int)$records[0]['id'])
                        ->about('老板佣金')
                        ->send($totalMain);

                    if ($totalRepurchase > 0) {
                        account($uid)
                            ->typeCode((string)$typeCode)
                            ->coinId($repurchaseCoinId)
                            ->fromId((int)$records[0]['id'])
                            ->about('老板佣金-复销')
                            ->send($totalRepurchase);
                    }
                }
            });
        } catch (\Throwable $e) {
            setErrLog($e);
            return false;
        }

        // 旁路扣积分（异常不影响入账）
        if ($totalMain > 0) {
            (new PointDeductService())->deductOnBonusCredit($uid, $totalMain);
        }
        return true;
    }

    /**
     * 按用户批量还原老板佣金入账（class=3），与 creditUserManageBatch 镜像。
     *
     * 依赖调用方已开启的事务；按持久化的 main_amount/repurchase_amount 精确扣回余额，
     * 逐条反向冲减统计并置 active=3。
     *
     * @param array $records 同一 uid 的 class=3 派生记录（需含 main_amount/repurchase_amount/finish）
     * @return float 实际扣回金额合计（主+复销）
     */
    public function rollbackManageBatch(array $records): float
    {
        if (empty($records)) {
            return 0.0;
        }
        $uid = (int)$records[0]['uid'];
        $class = (int)($records[0]['class'] ?? 3);
        $repurchaseConfig = self::getRepurchaseConfig();
        $repurchaseCoinId = (int)$repurchaseConfig['coin_id'];

        $coinMain = $this->systemCoinModel->find(1);
        $places = $coinMain ? (int)($coinMain['places'] ?? 2) : 2;

        $typeArr = arrConfig()->getParam('bonus_flow_id') ?? [];
        $typeCode = $typeArr[$class] ?? ('bonus' . $class);

        $sumMain = 0.0;
        $sumRepurchase = 0.0;
        $sumFinish = 0.0;
        foreach ($records as $earn) {
            $sumMain = (float)bcadd((string)$sumMain, (string)($earn['main_amount'] ?? 0), 6);
            $sumRepurchase = (float)bcadd((string)$sumRepurchase, (string)($earn['repurchase_amount'] ?? 0), 6);
            $sumFinish = (float)bcadd((string)$sumFinish, (string)($earn['finish'] ?? 0), 6);
        }

        $rollbackTotal = 0.0;
        if ($sumMain > 0) {
            account($uid)
                ->typeCode((string)$typeCode)
                ->coinId(1)
                ->fromId((int)$records[0]['id'])
                ->about('周期结算还原-老板佣金批量')
                ->dec(true)
                ->send($sumMain);
            $rollbackTotal = add($rollbackTotal, $sumMain, $places);
        }
        if ($sumRepurchase > 0) {
            $rpCoin = $this->systemCoinModel->find($repurchaseCoinId);
            $rp = $rpCoin ? (int)($rpCoin['places'] ?? 2) : 2;
            account($uid)
                ->typeCode((string)$typeCode)
                ->coinId($repurchaseCoinId)
                ->fromId((int)$records[0]['id'])
                ->about('周期结算还原-老板佣金复销批量')
                ->dec(true)
                ->send($sumRepurchase);
            $rollbackTotal = add($rollbackTotal, $sumRepurchase, $rp);
        }

        // 逐条反向统计并置退回态（与 reverseUserStats 镜像）
        foreach ($records as $earn) {
            $finish = (float)($earn['finish'] ?? 0);
            if ($finish > 0) {
                $this->reverseUserStats($earn, $finish, $places);
            }
            $this->financeEarningsModel->where(['id' => (int)$earn['id']])->save([
                'active' => 3,
                'rollback_amount' => $finish,
                'rollback_time' => msectime(),
            ]);
        }
        return $rollbackTotal;
    }

    /**
     * 获取阶梯式复销扣除的动态配置（阈值/比例/复销账户均来自系统配置，禁止硬编码）
     * 配置键位于 sysConfig('bonus')：
     *  - repurchase_tier1   第一阶梯阈值（默认 10000）
     *  - repurchase_tier2   第二阶梯阈值（默认 100000）
     *  - repurchase_rate1   第一阶梯扣除比例（默认 0.10）
     *  - repurchase_rate2   第二阶梯扣除比例（默认 0.20）
     * @return array
     */
    public static function getRepurchaseConfig(): array
    {
        $cfg = sysConfig('bonus') ?? [];
        return [
            'tier1_threshold' => (float)($cfg['repurchase_tier1'] ?? 10000),
            'tier2_threshold' => (float)($cfg['repurchase_tier2'] ?? 100000),
            'tier1_rate'      => (float)($cfg['repurchase_rate1'] ?? 10)/100,
            'tier2_rate'      => (float)($cfg['repurchase_rate2'] ?? 20)/100,
            'coin_id'         => 3,
        ];
    }

    /**
     * 获取用户调整等级（取后台调整的等级）
     * @param int $uid
     * @return int
     */
    public static function getUserEffectiveLevel(int $uid): int
    {
        // 取后台调整的会员级别（level 字段，后台调整会员等级时写入 level，
        // 与业绩级别 level_v 无关），用于佣金烧伤判定。
        $value = (new Users())->where('id', $uid)->value('level');
        if (empty($value)) {
            return 0;
        }
        return (int)$value;
    }

    /**
     * 计算阶梯式复销扣除金额（基于累计收益的分段累进差额算法）
     * 分段函数 T(x)：
     *  - x ≤ tier1：0
     *  - tier1 < x ≤ tier2：(x - tier1) * rate1
     *  - x > tier2：(tier2 - tier1) * rate1 + (x - tier2) * rate2
     * 复销 = T(累计 + 本次) - T(累计)，天然满足：
     *  - 累计 ≤ tier1：不扣除
     *  - tier1 < 累计 ≤ tier2：超出 tier1 部分扣 rate1
     *  - 累计 > tier2：超出 tier2 部分扣 rate2，tier1~tier2 部分扣 rate1
     * @param float $cumulative 本次入账前的累计收益
     * @param float $bonus 本次入账金额
     * @param array $cfg 动态配置（来自 getRepurchaseConfig）
     * @return float
     */
    public static function calcRepurchase(float $cumulative, float $bonus, array $cfg): float
    {
        $T = function (float $x) use ($cfg): float {
            $t1 = $cfg['tier1_threshold'];
            $t2 = $cfg['tier2_threshold'];
            $r1 = $cfg['tier1_rate'];
            $r2 = $cfg['tier2_rate'];
            if ($x <= $t1) {
                return 0.0;
            }
            if ($x <= $t2) {
                return ($x - $t1) * $r1;
            }
            return ($t2 - $t1) * $r1 + ($x - $t2) * $r2;
        };
        return $T($cumulative + $bonus) - $T($cumulative);
    }

    /**
     * 参数验证
     * @param array $data
     * @throws AppException
     */
    private function validateParams(array $data): void
    {
        if (empty($data['uid']) || !is_numeric($data['uid'])) {
            throw new AppException('用户ID无效');
        }
        if (!isset($data['bonus']) || !is_numeric($data['bonus']) || $data['bonus'] < 0) {
            throw new AppException('奖金金额必须为非负数');
        }
        if (empty($data['coin_id']) || !is_numeric($data['coin_id'])) {
            throw new AppException('入账账户ID无效');
        }
    }

    /**
     * 提取并格式化参数
     * @param array $data
     * @return array
     */
    private function extractParams(array $data): array
    {
        return [
            'uid' => (int)$data['uid'],
            'username' => $data['username'] ?? '',
            'class' => (int)$data['class'] ?? 0,
            'bonus' => (float)$data['bonus'] ?? 0,
            'other' => $data['other'] ?? '',
            'about' => $data['about'] ?? '',
            'from_id' => $data['from_id'] ?? null,
            'from_uid' => $data['from_uid'] ?? null,
            'from_name' => $data['from_name'] ?? null,
            'times' => (int)($data['times'] ?? 0),
            'ex_type' => (int)($data['ex_type'] ?? 0),
            'top_fire' => (float)($data['top_fire'] ?? 0),
            'enter_fire' => (float)($data['enter_fire'] ?? 0),
            'active' => (int)$data['active'] ?? 0,
            'coin_id' => (int)$data['coin_id'] ?? 0,
            'lock_start' => isset($data['lock_start']) ? (int)$data['lock_start'] : null,
            'unlock_time' => isset($data['unlock_time']) ? (int)$data['unlock_time'] : null,
            'earnings_detail' => $data['earnings_detail'] ?? [],
        ];
    }

    /**
     * 计算金额（理论金额、实际金额等）
     * @param array $params
     * @param int $places
     * @return array
     */
    private function calculateAmount(array $params, int $places): array
    {
        $bonus = add($params['bonus'], 0, $places);
        $topFire = add($params['top_fire'], 0, $places);
        $enterFire = add($params['enter_fire'], 0, $places);

        $amount = $bonus; // 理论入账金额
        $other = $params['other'];

        // 减封顶烧伤
        if ($topFire > 0) {
            $amount = sub($amount, $topFire, $places);
            $other .= '-' . (string)$topFire;
        }

        // 减入账烧伤
        if ($enterFire > 0) {
            $amount = sub($amount, $enterFire, $places);
            $other .= '-' . (string)$enterFire;
        }

        $rate = 1;
        $finish = mul($amount, $rate, $places); // 实际入账金额

        // 处理费率描述
        if ($rate != 1) {
            $other = '(' . $other . ')*' . (string)$rate;
        }

        // 奖金流水类型
        $ex = !empty($params['ex_type']) ? '_' . $params['ex_type'] : '';
        $typeArr = arrConfig()->getParam('bonus_flow_id' . $ex);
        $typeCode = $typeArr[$params['class']] ?? 0;

        return [
            'bonus' => $bonus,
            'top_fire' => $topFire,
            'enter_fire' => $enterFire,
            'amount' => $bonus,
            'other' => $other,
            'rate' => $rate,
            'finish' => $finish,
            'type_code' => $typeCode,
        ];
    }

    /**
     * 构建奖金主记录数据
     * @param array $params
     * @param array $calculated
     * @param int $places
     * @return array
     */
    private function buildEarningsData(array $params, array $calculated, int $places): array
    {
        return [
            'uid' => $params['uid'],
            'username' => $params['username'],
            'coin_id' => $params['coin_id'],
            'class' => $params['class'],
            'ex_type' => $params['ex_type'],
            'amount' => $calculated['amount'],
            'rate' => $calculated['rate'],
            'times' => $params['times'],
            'top_fire' => $calculated['top_fire'],
            'enter_fire' => $calculated['enter_fire'],
            'finish' => $calculated['finish'],
            'about' => $params['about'],
            'other' => $calculated['other'],
            'from_id' => $params['from_id'],
            'from_uid' => $params['from_uid'],
            'from_name' => $params['from_name'],
            'active' => $params['active'],
            'lock_start' => $params['lock_start'],
            'unlock_time' => $params['unlock_time'],
            'create_time' => msectime(),
            'pass_time' => $params['active'] == 1 ? msectime() : null
        ];
    }

    /**
     * 插入奖金明细
     * @param array $details
     * @param int $earningsId
     * @throws AppException
     */
    private function insertEarningsDetail(array $details, int $earningsId): void
    {
        if (empty($details)) {
            return;
        }

        foreach ($details as &$detail) {
            $detail['earnings_id'] = $earningsId;
        }

        $insertResult = $this->financeEarningsDetailModel->insertAll($details);
        if (!$insertResult) {
            throw new AppException('添加奖金明细记录失败');
        }
    }

    /**
     * 更新用户收益统计（用户总表、日收益、总收益）
     * @param array $params
     * @param float $finishAmount
     * @param int $places
     * @throws AppException
     */
    private function updateUserStats(array $params, float $finishAmount, int $places, float $waitDelta = 0): void
    {
        $uid = $params['uid'];
        $class = $params['class'];
        $nDate = date('Y-m-d');

        // 更新用户总表统计
        $userTotalData = [
            'income' => Db::raw("income + {$finishAmount}"),
            'income_today' => Db::raw("income_today + {$finishAmount}")
        ];
        // 锁定奖金（active=0）记录时计入未入账金额，待实际入账后扣减
        if ($waitDelta > 0) {
            $userTotalData['wait_income'] = Db::raw("wait_income + {$waitDelta}");
        }
        if (in_array($class, [1, 2, 3, 7])) {
            $userTotalData['has_bonus_limit'] = Db::raw("has_bonus_limit + {$finishAmount}");
        }
        $updateSuccess = $this->userTotalModel->where(['uid' => $uid])->save($userTotalData);
        if ($updateSuccess === false) { // 注意：save返回0可能是正常情况（无数据变更）
            throw new AppException('更新用户收益统计失败');
        }

        // 更新日收益统计（通用方法）
        $this->updateIncomeStats(
            $this->userIncomeModel,
            ['uid' => $uid, 'type' => $class, 'income_date' => $nDate],
            ['uid' => $uid, 'type' => $class, 'income_date' => $nDate, 'create_time' => msectime()],
            $finishAmount,
            '添加用户奖金日累计记录失败'
        );

        // 更新总收益统计（通用方法）
        $this->updateIncomeStats(
            $this->userIncomeTotalModel,
            ['uid' => $uid, 'type' => $class],
            ['uid' => $uid, 'type' => $class, 'create_time' => msectime()],
            $finishAmount,
            '添加用户奖金总累计记录失败'
        );
    }

    /**
     * 通用收益统计更新方法（查询-新增/更新）
     * @param $model
     * @param array $queryWhere
     * @param array $insertData
     * @param float $amount
     * @param string $errorMsg
     * @throws AppException
     */
    private function updateIncomeStats($model, array $queryWhere, array $insertData, float $amount, string $errorMsg): void
    {
        $info = $model->where($queryWhere)->find();
        if ($info) {
            $updateResult = $info->inc('amount', $amount)->save();
        } else {
            $insertData['amount'] = $amount;
            $updateResult = $model->insert($insertData);
        }

        if ($updateResult === false) {
            throw new AppException($errorMsg);
        }
    }

    /**
     * 反向冲减用户收益统计（退款回滚时使用，与 updateUserStats 镜像）
     * 仅对 active=1(已入账) 与 active=0(未入账但结算时已累加统计) 的记录都需要反向：
     * 结算时统计已在 entryBonus 内累加，回滚需抵消，避免统计虚高影响封顶/升级。
     * @param array $earn 奖金记录(finance_earnings 行)
     * @param float $amount 需冲减金额
     * @param int $places 币种精度
     */
    private function reverseUserStats(array $earn, float $amount, int $places): void
    {
        $uid = (int)$earn['uid'];
        $class = (int)$earn['class'];
        $amount = number_format($amount, $places, '.', '');
        $nDate = date('Y-m-d');

        // 用户总表：income / income_today / has_bonus_limit（仅 class∈[1,2,3,7]）
        $userTotalData = [
            'income' => Db::raw("income - {$amount}"),
            'income_today' => Db::raw("income_today - {$amount}")
        ];
        if (in_array($class, [1, 2, 3, 7])) {
            $userTotalData['has_bonus_limit'] = Db::raw("has_bonus_limit - {$amount}");
        }
        // 被冲减记录仍为锁定(active=0)时，同步冲减未入账金额，保持 income - wait_income 准确
        if (($earn['active'] ?? 0) == 0) {
            $userTotalData['wait_income'] = Db::raw("wait_income - {$amount}");
        }
        $this->userTotalModel->where(['uid' => $uid])->save($userTotalData);

        // 总收益统计（按 uid+type 聚合，无日期，精确反向）
        $totalInfo = $this->userIncomeTotalModel->where(['uid' => $uid, 'type' => $class])->find();
        if ($totalInfo) {
            $totalInfo->dec('amount', (float)$amount)->save();
        }

        // 日收益统计（按 uid+type+date）：仅当存在当日记录时反向，避免跨日误改历史日报
        $dayInfo = $this->userIncomeModel->where(['uid' => $uid, 'type' => $class, 'income_date' => $nDate])->find();
        if ($dayInfo) {
            $dayInfo->dec('amount', (float)$amount)->save();
        }
    }

    /**
     * 订单退款奖金回滚
     * 在调用方（ReturnService）已开启的事务内执行；内部以嵌套事务(savepoint) + 行锁保证一致性。
     * 幂等：以退货申请 return_id 为唯一键写回滚台账，重复调用直接跳过。
     * @param int $orderId 订单ID（finance_earnings.from_id）
     * @param int $returnId 退货申请ID（台账唯一键，防重复回滚）
     * @param int $adminId 操作管理员ID
     * @param string $adminName 操作管理员名
     * @param float|null $ratio 回滚比例(0~1)，为空则按 PV 比例自动计算
     * @return bool
     */
    public function rollbackOrderBonus(int $orderId, int $returnId, int $adminId = 0, string $adminName = '', ?float $ratio = null): bool
    {
        // 幂等：台账已存在则跳过（防重复回滚）
        $refundModel = new FinanceBonusRefund();
        if ($refundModel->where(['return_id' => $returnId])->find()) {
            setErrLog("退款奖金回滚：return_id={$returnId} 已处理，跳过");
            return true;
        }

        // 计算 PV 比例（部分退款差异化）
        $orderGoodsModel = new MallOrderGoods();
        $orderTotalPv = (float)$orderGoodsModel->where(['order_id' => $orderId])->sum('pv_value');
        $refundPv = 0;
        $returnGoods = (new MallReturnGoods())->where(['return_id' => $returnId])->select();
        if (!$returnGoods->isEmpty()) {
            foreach ($returnGoods as $rg) {
                $og = $orderGoodsModel->where(['id' => $rg['order_goods_id']])->find();
                if ($og) {
                    $refundPv = add($refundPv, mul((float)$og['pv'], (int)$rg['return_quantity'], 6), 6);
                }
            }
        }

        if ($ratio === null) {
            if ($orderTotalPv > 0 && $refundPv <= 0) {
                // 仅退款等无退货商品记录场景：视为整单全额退款
                $ratio = 1;
            } else {
                $ratio = $orderTotalPv > 0 ? min(1, $refundPv / $orderTotalPv) : 1;
            }
        }
        $ratio = max(0, min(1, (float)$ratio));

        try {
            Db::transaction(function () use ($orderId, $returnId, $adminId, $adminName, $ratio, $refundModel, $orderGoodsModel, $refundPv, $orderTotalPv) {
                // 查询该订单全部待回滚奖金记录（事务内行锁，防止并发重复回滚）
                $list = $this->financeEarningsModel
                    ->where(['from_id' => $orderId])
                    ->where('active', 'in', [0, 1])
                    ->lock(true)
                    ->select();

                $totalRollback = 0;
                foreach ($list as $item) {
                    $item = $item->toArray();
                    $coinInfo = $this->systemCoinModel->find($item['coin_id']);
                    $places = $coinInfo ? (int)($coinInfo['places'] ?? 2) : 2;
                    $perRecord = round((float)$item['finish'] * $ratio, $places);
                    if ($perRecord <= 0) {
                        continue;
                    }

                    // 复用原奖金流水类型（含 ex_type 后缀），回滚以减额记录
                    $ex = !empty($item['ex_type']) ? '_' . $item['ex_type'] : '';
                    $typeArr = arrConfig()->getParam('bonus_flow_id' . $ex);
                    $typeCode = $typeArr[$item['class']] ?? 0;

                    if ($item['active'] == 1) {
                        // 已入账：从用户平台余额扣回
                        account($item['uid'])
                            ->typeCode($typeCode)
                            ->coinId($item['coin_id'])
                            ->fromId($returnId)
                            ->about('退款奖金回滚-' . ($item['about'] ?? ''))
                            ->dec(true)
                            ->send($perRecord);
                    }
                    // 未入账(active=0)：不扣余额，但需反向结算时已累加的统计
                    $this->reverseUserStats($item, $perRecord, $places);

                    // 置退回态并记录回滚金额/时间
                    $this->financeEarningsModel->where(['id' => $item['id']])->save([
                        'active' => 3,
                        'rollback_amount' => $perRecord,
                        'rollback_time' => msectime()
                    ]);

                    $totalRollback = add($totalRollback, $perRecord, $places);
                }

                // 写回滚台账（return_id 唯一，防重复）
                $refundModel->insert([
                    'order_id' => $orderId,
                    'return_id' => $returnId,
                    'refund_pv' => $refundPv,
                    'order_total_pv' => $orderTotalPv,
                    'ratio' => $ratio,
                    'total_rollback' => $totalRollback,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'create_time' => msectime()
                ]);
            });
        } catch (\Throwable $e) {
            setErrLog('退款奖金回滚失败 order_id=' . $orderId . ' return_id=' . $returnId . ': ' . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * 还原单条派生奖金入账（周期结算：帮扶佣金 class=7 / 老板佣金 class=3）
     *
     * 与 entryBonus 的入账动作逐一镜像，在调用方（DayWage::rollbackWage）已开启的事务内执行：
     *  - 已入账(active=1)：按资金流水分表 from_id=本奖金记录id 反查入账流水（主账户 + 复销账户），逐笔等额扣回；
     *  - 反向冲减用户统计：user_total(income/income_today/has_bonus_limit)、user_income(日)、user_income_total(总)；
     *  - 记录置 active=3 并写 rollback_amount/rollback_time，保留审计痕迹且不会被再次入账；
     *  - 积分扣减（pointDeduct）不在本方法处理：其流水分表 from_id=0 无法按奖金记录关联，
     *    由调用方按结算时间窗统一回补。
     *
     * @param array $earn finance_earnings 派生奖金记录行
     * @return float 从用户账户实际扣回的金额合计（主账户+复销账户）
     * @throws AppException|\Exception 失败抛出，由外层事务回滚
     */
    public function rollbackEarnings(array $earn): float
    {
        $earnId = (int)$earn['id'];
        $uid = (int)$earn['uid'];
        $coinInfo = $this->systemCoinModel->find($earn['coin_id'] ?? 1);
        $places = $coinInfo ? (int)($coinInfo['places'] ?? 2) : 2;
        $finish = round((float)$earn['finish'], $places);
        $rollbackTotal = 0.0;

        // 1. 已入账：按 from_id=earningsId 反查资金流水（主币种 + 复销币种分表），逐笔等额扣回
        if (($earn['active'] ?? 0) == 1 && $finish > 0) {
            $coinIds = [(int)($earn['coin_id'] ?? 1)];
            $repurchaseCoinId = (int)(self::getRepurchaseConfig()['coin_id'] ?? 3);
            if (!in_array($repurchaseCoinId, $coinIds, true)) {
                $coinIds[] = $repurchaseCoinId;
            }
            foreach ($coinIds as $cid) {
                $coin = $this->systemCoinModel->find($cid);
                if (empty($coin) || empty($coin['name_en'])) {
                    continue;
                }
                $table = 'finance_water_' . $coin['name_en'];
                try {
                    $waters = Db::table($table)
                        ->where('from_id', $earnId)
                        ->where('amount', '>', 0)
                        ->select();
                } catch (\Throwable $e) {
                    // 分表缺失等异常不阻断其它账户扣回，记日志待人工排查
                    setErrLog('周期结算还原-流水分表查询异常 table=' . $table . ': ' . $e->getMessage());
                    continue;
                }
                foreach ($waters as $w) {
                    $amt = (float)$w['amount'];
                    if ($amt <= 0) {
                        continue;
                    }
                    account($uid)
                        ->typeCode((string)$w['type_code'])
                        ->coinId($cid)
                        ->fromId($earnId)
                        ->about('周期结算还原-' . ($w['about'] ?? ''))
                        ->dec(true)
                        ->send($amt);
                    $rollbackTotal = add($rollbackTotal, $amt, $places);
                }
            }
        }

        // 2. 反向冲减用户收益统计（与 updateUserStats 镜像，income/income_today/has_bonus_limit、日/总收益）
        if ($finish > 0) {
            $this->reverseUserStats($earn, $finish, $places);
        }

        // 3. 置还原态（active=3 不再入账，保留原记录作审计）
        $this->financeEarningsModel->where(['id' => $earnId])->save([
            'active' => 3,
            'rollback_amount' => $finish,
            'rollback_time' => msectime(),
        ]);

        return $rollbackTotal;
    }
}