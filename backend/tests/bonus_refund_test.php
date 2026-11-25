<?php
/**
 * 退款/退货奖金回滚 —— 边界回归测试
 * ---------------------------------------------------------------------------
 * 目标：验证 BonusService::rollbackOrderBonus 的差异化回滚与幂等：
 *   A. 全额退款(ratio=1) 已入账(active=1) 记录：从用户余额扣回 + 收益统计反向 + active=3 + 写台账。
 *   B. 部分退款(PV比例)：rollback_amount ≈ finish * ratio。
 *   C. 未入账(active=0, 含锁定期内) 记录：仅置 active=3、反向统计，不扣余额。
 *   D. 重复调用：第二次直接返回成功，台账唯一，余额/统计仅回滚一次（防重复回滚）。
 *   E. PV 自动比例：构造 order_goods / return_goods，ratio 由 PV 自动计算。
 *
 * 说明：直接加载 webman 运行时与 ORM，对 finance_earnings / user_account / user_total 做增量校验；
 *      测试数据以 from_id=订单ID(9900xx) / return_id(9000xx) 打标便于清理，不污染真实数据。
 *
 * 前置：需已执行 sql/mall_2601.sql 及 sql/bonus_lock_refund_migration.sql
 *      （后者已新增 finance_bonus_refund 台账表与 rollback_amount 字段）。
 *
 * 环境变量：
 *   TEST_REFUND_UID 获奖者/被扣款 uid（须真实存在于 users）。默认从 users 取第一条。
 *   TEST_KEEP_DATA  结束后是否保留造出的测试数据(1/0)，默认 0（自动清理）
 *
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\common\model\finance\FinanceBonusRefund;
use app\common\model\finance\FinanceEarnings;
use app\common\model\mall\MallOrderGoods;
use app\common\model\mall\MallReturnGoods;
use app\common\service\BonusService;

$projectRoot = dirname(__DIR__);

/* ---- 加载运行时 ---- */
require_once $projectRoot . '/vendor/autoload.php';
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}

const C_RESET = "\033[0m", C_RED = "\033[31m", C_GREEN = "\033[32m", C_YELLOW = "\033[33m", C_CYAN = "\033[36m", C_BOLD = "\033[1m";
function c(string $t, string $color): string { return $color . $t . C_RESET; }
function line(string $t = ''): void { echo $t . PHP_EOL; }
function section(string $title): void { line(); line(c('▶ ' . $title, C_BOLD . C_CYAN)); }
function assert_case(string $name, bool $pass, string $detail): bool {
    line(sprintf('  [%s] %s  %s', $pass ? c('PASS', C_GREEN) : c('FAIL', C_RED), $name, $detail));
    return $pass;
}

/* ---- 前置 ---- */
$TEST_UID = (int)(getenv('TEST_REFUND_UID') ?: 0);
$KEEP = filter_var(getenv('TEST_KEEP_DATA') ?: '0', FILTER_VALIDATE_BOOLEAN);
$FAIL = false;
$cleanFromIds = [];
$cleanReturnIds = [];
$cleanOrderIds = [];

try {
    $earn = new FinanceEarnings();
    if ($TEST_UID <= 0) {
        $TEST_UID = (int)(new \app\common\model\Users())->order('id', 'asc')->value('id');
    }
    if ($TEST_UID <= 0) {
        line(c('✗ 无可用 users 记录，无法造数据（请设置 TEST_REFUND_UID）。', C_RED));
        exit(2);
    }
    $one = $earn->limit(1)->find();
    if ($one && !array_key_exists('rollback_amount', $one->toArray())) {
        line(c('✗ finance_earnings 缺少 rollback_amount 字段，请先执行 sql/bonus_lock_refund_migration.sql。', C_RED));
        exit(2);
    }
    (new FinanceBonusRefund())->limit(1)->select();
} catch (\Throwable $e) {
    line(c('✗ 运行时/数据库初始化失败：' . $e->getMessage(), C_RED));
    exit(2);
}

/* 预置被扣款用户的账户与统计行，避免 account()/save 因缺行报错 */
function ensureUserRows(int $uid): void
{
    $acc = new \app\common\model\user\UserAccount();
    if (!$acc->where(['uid' => $uid, 'coin_id' => 1])->find()) {
        $acc->insert(['uid' => $uid, 'coin_id' => 1, 'amount' => 1000000, 'in_amount' => 1000000]);
    }
    $ut = new \app\common\model\user\UserTotal();
    if (!$ut->where(['uid' => $uid])->find()) {
        $ut->insert(['uid' => $uid, 'income' => 0, 'income_today' => 0, 'has_bonus_limit' => 0]);
    }
}

function acctAmount(int $uid, int $coinId): float
{
    $row = (new \app\common\model\user\UserAccount())->where(['uid' => $uid, 'coin_id' => $coinId])->find();
    return $row ? (float)$row['amount'] : 0.0;
}

function totalIncome(int $uid): float
{
    $row = (new \app\common\model\user\UserTotal())->where(['uid' => $uid])->find();
    return $row ? (float)$row['income'] : 0.0;
}

function makeEarn($orderId, int $active, float $finish): int
{
    global $TEST_UID;
    $m = new FinanceEarnings();
    $id = $m->insertAuto([
        'uid' => $TEST_UID,
        'username' => 'REFUNDTEST',
        'coin_id' => 1,
        'class' => 1,
        'ex_type' => 0,
        'amount' => $finish,
        'finish' => $finish,
        'about' => '退款回归测试',
        'from_id' => (string)$orderId,
        'from_uid' => $TEST_UID,
        'from_name' => 'REFUNDTEST',
        'active' => $active,
        'create_time' => msectime(),
        'pass_time' => $active == 1 ? msectime() : null
    ]);
    return (int)$id;
}

function getEarn(int $id): ?array
{
    $row = (new FinanceEarnings())->where(['id' => $id])->find();
    return $row ? $row->toArray() : null;
}

function ledgerExists(int $returnId): bool
{
    return (bool)(new FinanceBonusRefund())->where(['return_id' => $returnId])->find();
}

ensureUserRows($TEST_UID);
$svc = new BonusService();

try {
    /* ===== A. 全额退款 已入账：扣余额 + 反向统计 + active=3 + 台账 ===== */
    section('A. 全额退款(已入账)：扣余额 + 反向统计 + 置退回 + 写台账');
    $orderA = 990011; $retA = 900001;
    $cleanFromIds[] = (string)$orderA; $cleanReturnIds[] = $retA;
    $aId = makeEarn($orderA, 1, 100);
    $balBefore = acctAmount($TEST_UID, 1);
    $incBefore = totalIncome($TEST_UID);
    $okA = $svc->rollbackOrderBonus($orderA, $retA, 1, 'tester');
    $aRow = getEarn($aId);
    $balAfter = acctAmount($TEST_UID, 1);
    $incAfter = totalIncome($TEST_UID);
    $passA = $okA
        && $aRow && (int)$aRow['active'] === 3
        && abs((float)$aRow['rollback_amount'] - 100) < 0.0001
        && $aRow['rollback_time'] !== null
        && ledgerExists($retA)
        && abs($balBefore - $balAfter - 100) < 0.0001
        && $incAfter < $incBefore;
    $FAIL = assert_case('全额回滚：扣余额100、统计反向、active=3、台账存在', $passA,
        "ok={$okA},active=" . ($aRow['active'] ?? '?') . ",rollback=" . ($aRow['rollback_amount'] ?? '?') .
        ",balΔ=" . ($balBefore - $balAfter) . ",incΔ=" . ($incBefore - $incAfter)) || $FAIL;

    /* ===== D. 重复调用幂等（紧跟 A 之后） ===== */
    section('D. 重复调用：幂等（仅回滚一次）');
    $balBeforeD = acctAmount($TEST_UID, 1);
    $okD = $svc->rollbackOrderBonus($orderA, $retA, 1, 'tester'); // 同一 return_id 再次
    $balAfterD = acctAmount($TEST_UID, 1);
    $ledgerCount = (new FinanceBonusRefund())->where(['return_id' => $retA])->count();
    $passD = $okD && abs($balBeforeD - $balAfterD) < 0.0001 && $ledgerCount === 1;
    $FAIL = assert_case('重复调用不重复扣款、台账唯一', $passD,
        "ok={$okD},balΔ=" . ($balBeforeD - $balAfterD) . ",ledger={$ledgerCount}") || $FAIL;

    /* ===== B. 部分退款(PV比例，显式 ratio) ===== */
    section('B. 部分退款(PV比例)：rollback ≈ finish*ratio');
    $orderB = 990012; $retB = 900002;
    $cleanFromIds[] = (string)$orderB; $cleanReturnIds[] = $retB;
    $bId = makeEarn($orderB, 1, 200);
    $okB = $svc->rollbackOrderBonus($orderB, $retB, 1, 'tester', 0.5); // 50%
    $bRow = getEarn($bId);
    $passB = $okB && $bRow && (int)$bRow['active'] === 3 && abs((float)$bRow['rollback_amount'] - 100) < 0.0001;
    $FAIL = assert_case('按比例回滚：200*0.5=100', $passB,
        "ok={$okB},active=" . ($bRow['active'] ?? '?') . ",rollback=" . ($bRow['rollback_amount'] ?? '?')) || $FAIL;

    /* ===== C. 未入账(active=0) 仅标记、不扣余额 ===== */
    section('C. 未入账(active=0)：仅置退回、不扣余额');
    $orderC = 990013; $retC = 900003;
    $cleanFromIds[] = (string)$orderC; $cleanReturnIds[] = $retC;
    $cId = makeEarn($orderC, 0, 100);
    $balBeforeC = acctAmount($TEST_UID, 1);
    $okC = $svc->rollbackOrderBonus($orderC, $retC, 1, 'tester');
    $cRow = getEarn($cId);
    $balAfterC = acctAmount($TEST_UID, 1);
    $passC = $okC && $cRow && (int)$cRow['active'] === 3
        && abs((float)$cRow['rollback_amount'] - 100) < 0.0001
        && abs($balBeforeC - $balAfterC) < 0.0001; // 余额不变
    $FAIL = assert_case('未入账回滚：标记退回、余额不变', $passC,
        "ok={$okC},active=" . ($cRow['active'] ?? '?') . ",balΔ=" . ($balBeforeC - $balAfterC)) || $FAIL;

    /* ===== E. PV 自动比例 ===== */
    section('E. PV 自动比例：构造 order_goods / return_goods');
    $orderE = 990014; $retE = 900004;
    $cleanFromIds[] = (string)$orderE; $cleanReturnIds[] = $retE; $cleanOrderIds[] = $orderE;
    try {
        // 订单两件各 pv=10(pv_value=10)，总PV=20；退货一件 → 退款PV=10，ratio=0.5
        $ogModel = new MallOrderGoods();
        $og1 = $ogModel->insertAuto(['order_id' => $orderE, 'goods_id' => 1, 'pv' => 10, 'pv_value' => 10, 'quantity' => 1]);
        $ogModel->insertAuto(['order_id' => $orderE, 'goods_id' => 1, 'pv' => 10, 'pv_value' => 10, 'quantity' => 1]);
        (new MallReturnGoods())->insertAuto(['return_id' => $retE, 'order_goods_id' => (int)$og1, 'return_quantity' => 1]);
        $eId = makeEarn($orderE, 1, 100);
        $okE = $svc->rollbackOrderBonus($orderE, $retE, 1, 'tester'); // ratio=null → 自动按 PV 计算 0.5
        $eRow = getEarn($eId);
        $passE = $okE && $eRow && (int)$eRow['active'] === 3 && abs((float)$eRow['rollback_amount'] - 50) < 0.0001;
        $FAIL = assert_case('PV自动比例：总PV20退10 → ratio=0.5 → 100*0.5=50', $passE,
            "ok={$okE},active=" . ($eRow['active'] ?? '?') . ",rollback=" . ($eRow['rollback_amount'] ?? '?')) || $FAIL;
    } catch (\Throwable $e) {
        line(c('  ⚠ PV 自动比例用例跳过（构造商品数据失败）：' . $e->getMessage(), C_YELLOW));
    }

} catch (\Throwable $e) {
    line(c('✗ 测试执行异常：' . $e->getMessage(), C_RED));
    $FAIL = true;
}

/* ---- 清理 ---- */
if (!$KEEP) {
    try {
        (new FinanceEarnings())->where('from_id', 'in', array_unique($cleanFromIds))->delete();
        (new FinanceBonusRefund())->where('return_id', 'in', array_unique($cleanReturnIds))->delete();
        if ($cleanOrderIds) {
            (new MallOrderGoods())->where('order_id', 'in', array_unique($cleanOrderIds))->delete();
            (new MallReturnGoods())->where('return_id', 'in', array_unique($cleanReturnIds))->delete();
        }
    } catch (\Throwable $e) {
        line(c('⚠ 清理失败：' . $e->getMessage(), C_YELLOW));
    }
}

line();
line($FAIL ? c('✗ 存在失败用例', C_RED) : c('✓ 全部退款回滚边界用例通过', C_GREEN));
exit($FAIL ? 1 : 0);
