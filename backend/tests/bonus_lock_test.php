<?php
/**
 * 普通商品三类奖金"签收满7天入账锁定" —— 边界回归测试
 * ---------------------------------------------------------------------------
 * 目标：验证 CheckBonus 入账锁定逻辑：
 *   A. 未签收(lock_start=0)：creditUnlockedBonuses 不入账（active 仍为 0）。
 *   B. onOrderSigned：签收后回填 lock_start/unlock_time；重复签收不覆盖已回填值（幂等）。
 *   C. 已签收满7天(unlock_time<=now)：creditUnlockedBonuses 自动入账(active=1, pass_time 设置)。
 *   D. 重复调用 creditUnlockedBonuses：已入账记录不重复入账（幂等）。
 *
 * 说明：直接加载 webman 运行时与 ORM，对 finance_earnings 做增量校验；
 *      测试数据以 from_id 打标（LOCKTEST_*）便于清理，不污染真实数据。
 *
 * 前置：需已执行 sql/mall_2601.sql 及 sql/bonus_lock_refund_migration.sql
 *      （后者已为 finance_earnings 增加 lock_start/unlock_time 字段）。
 *
 * 环境变量：
 *   TEST_LOCK_UID   获奖者 uid（须真实存在于 users）。默认从 users 取第一条。
 *   TEST_KEEP_DATA  结束后是否保留造出的测试数据(1/0)，默认 0（自动清理）
 *
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\common\model\finance\FinanceEarnings;
use app\queue\redis\bonus\CheckBonus;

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

/* ---- 前置：连接 & 字段检查 ---- */
$TEST_UID = (int)(getenv('TEST_LOCK_UID') ?: 0);
$KEEP = filter_var(getenv('TEST_KEEP_DATA') ?: '0', FILTER_VALIDATE_BOOLEAN);
$FAIL = false;
$cleanFromIds = [];

try {
    $earn = new FinanceEarnings();
    if ($TEST_UID <= 0) {
        $TEST_UID = (int)(new \app\common\model\Users())->order('id', 'asc')->value('id');
    }
    if ($TEST_UID <= 0) {
        line(c('✗ 无可用 users 记录，无法造数据（请设置 TEST_LOCK_UID）。', C_RED));
        exit(2);
    }
    $one = $earn->limit(1)->find();
    if ($one && !array_key_exists('lock_start', $one->toArray())) {
        line(c('✗ finance_earnings 缺少 lock_start 字段，请先执行 sql/bonus_lock_refund_migration.sql。', C_RED));
        exit(2);
    }
} catch (\Throwable $e) {
    line(c('✗ 运行时/数据库初始化失败：' . $e->getMessage(), C_RED));
    exit(2);
}

/**
 * 造一条普通商品锁定奖金测试记录
 * @param string $fromId 测试来源标记
 * @param int $active 0/1
 * @param int $lockStart 锁定起点(毫秒)，0=未签收
 * @param int $unlockTime 可入账时间(毫秒)
 */
function makeEarn(string $fromId, int $active, int $lockStart, int $unlockTime): int
{
    global $TEST_UID;
    $m = new FinanceEarnings();
    $id = $m->insertAuto([
        'uid' => $TEST_UID,
        'username' => 'LOCKTEST',
        'coin_id' => 1,
        'class' => 1, // 推广佣金（锁定类）
        'ex_type' => 0,
        'amount' => 100,
        'finish' => 100,
        'about' => '锁定回归测试',
        'from_id' => $fromId,
        'from_uid' => $TEST_UID,
        'from_name' => 'LOCKTEST',
        'active' => $active,
        'lock_start' => $lockStart,
        'unlock_time' => $unlockTime,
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

$check = new CheckBonus();
$now = msectime();
$DAY7 = 7 * 86400 * 1000;

try {
    /* ===== A. 未签收(lock_start=0) 不入账 ===== */
    section('A. 未签收(lock_start=0)：定时任务不入账');
    $aId = makeEarn('LOCKTEST_A', 0, 0, 0);
    $cleanFromIds[] = 'LOCKTEST_A';
    $check->creditUnlockedBonuses();
    $aRow = getEarn($aId);
    $passA = $aRow && (int)$aRow['active'] === 0 && $aRow['pass_time'] === null;
    $FAIL = assert_case('未签收记录保持待入账', $passA,
        $aRow ? "active={$aRow['active']},pass_time=" . var_export($aRow['pass_time'], true) : '记录丢失') || $FAIL;

    /* ===== B. onOrderSigned 回填 + 幂等 ===== */
    section('B. onOrderSigned 回填锁定日期（幂等）');
    $bId = makeEarn('LOCKTEST_B', 0, 0, 0);
    $cleanFromIds[] = 'LOCKTEST_B';
    $recTime = $now - $DAY7 + 1000; // 假设签收于7天前+1ms
    $check->onOrderSigned('LOCKTEST_B', $recTime);
    $bRow = getEarn($bId);
    $expectUnlock = $recTime + $DAY7;
    $passB1 = $bRow && (int)$bRow['lock_start'] === $recTime && (int)$bRow['unlock_time'] === $expectUnlock;
    $FAIL = assert_case('签收回填 lock_start/unlock_time', $passB1,
        $bRow ? "lock_start={$bRow['lock_start']},unlock_time={$bRow['unlock_time']}" : '记录丢失') || $FAIL;

    // 重复签收：以新的 recTime 调用，应不覆盖已回填（幂等）
    $check->onOrderSigned('LOCKTEST_B', $recTime + 999999);
    $bRow2 = getEarn($bId);
    $passB2 = $bRow2 && (int)$bRow2['lock_start'] === $recTime;
    $FAIL = assert_case('重复签收不覆盖已回填', $passB2,
        $bRow2 ? "lock_start={$bRow2['lock_start']}" : '记录丢失') || $FAIL;

    /* ===== C. 已签收满7天：自动入账 ===== */
    section('C. 已签收满7天(unlock_time<=now)：自动入账');
    $cId = makeEarn('LOCKTEST_C', 0, $now - $DAY7 - 1000, $now - 1000); // 签收满7天，可入账时间已过
    $cleanFromIds[] = 'LOCKTEST_C';
    $check->creditUnlockedBonuses();
    $cRow = getEarn($cId);
    $passC = $cRow && (int)$cRow['active'] === 1 && $cRow['pass_time'] !== null;
    $FAIL = assert_case('满7天记录自动入账', $passC,
        $cRow ? "active={$cRow['active']},pass_time=" . var_export($cRow['pass_time'], true) : '记录丢失') || $FAIL;

    /* ===== D. 重复调用幂等 ===== */
    section('D. 重复调用 creditUnlockedBonuses 幂等');
    $passTimeBefore = $cRow['pass_time'];
    $check->creditUnlockedBonuses(); // 再次执行
    $cRow2 = getEarn($cId);
    $passD = $cRow2 && (int)$cRow2['active'] === 1 && $cRow2['pass_time'] === $passTimeBefore;
    $FAIL = assert_case('已入账记录不重复入账', $passD,
        $cRow2 ? "active={$cRow2['active']},pass_time 稳定=" . ($cRow2['pass_time'] === $passTimeBefore) : '记录丢失') || $FAIL;

} catch (\Throwable $e) {
    line(c('✗ 测试执行异常：' . $e->getMessage(), C_RED));
    $FAIL = true;
}

/* ---- 清理 ---- */
if (!$KEEP) {
    try {
        (new FinanceEarnings())->where('from_id', 'in', array_unique($cleanFromIds))->delete();
    } catch (\Throwable $e) {
        line(c('⚠ 清理失败：' . $e->getMessage(), C_YELLOW));
    }
}

line();
line($FAIL ? c('✗ 存在失败用例', C_RED) : c('✓ 全部锁定边界用例通过', C_GREEN));
exit($FAIL ? 1 : 0);
