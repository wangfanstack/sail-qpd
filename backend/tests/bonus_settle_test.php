<?php
/**
 * 周期奖金结算（帮扶佣金/老板佣金）—— 防重复结算回归测试
 * ---------------------------------------------------------------------------
 * 目标：验证 DayWage::startWage 的单一职责与防重复语义：
 *   1. 首次执行：处理未结算的 class(1/2) 来源记录，来源行 settle_status 置 1、写 settle_time。
 *   2. 重复执行（模拟调用处按小时/日/周多次触发）：来源行已 settle_status=1，不再重复纳入，
 *      不产生新的帮扶佣金(class=7)/老板佣金(class=3) 派生记录（核心回归：防重复不靠时间窗口）。
 *   3. 新增一条未结算来源记录后再次执行：仅新记录被结算，历史已结算记录不重复。
 *
 * 说明：本测试直接加载 webman 运行时与 ORM，对 finance_earnings 做增量校验；
 *      不依赖 HTTP 服务。以 from_uid 打标（TEST_FROM_UID）便于清理，避免污染真实数据。
 *
 * 前置：需已执行 sql/mall_2601.sql 及 sql/bonus_boss_incubate_config.sql
 *      （后者已为 finance_earnings 增加 settle_status/settle_time 字段）。
 *
 * 环境变量：
 *   TEST_SETTLE_UID       用于造数据的来源获奖者 uid（须真实存在于 users）。默认从 users 取第一条。
 *   TEST_SETTLE_BONUS     造数据的来源奖金额，默认 100
 *   TEST_KEEP_DATA        结束后是否保留造出的测试数据(1/0)，默认 0（自动清理）
 *
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\common\model\finance\FinanceEarnings;
use app\queue\redis\fast\DayWage;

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
$FROM_TAG = 9990001; // 测试专用来源标记 from_uid，便于清理
$SOURCE_UID = (int)(getenv('TEST_SETTLE_UID') ?: 0);
$SOURCE_BONUS = (float)(getenv('TEST_SETTLE_BONUS') ?: 100);
$KEEP = filter_var(getenv('TEST_KEEP_DATA') ?: '0', FILTER_VALIDATE_BOOLEAN);

try {
    $earn = new FinanceEarnings();
    if ($SOURCE_UID <= 0) {
        $SOURCE_UID = (int)(new \app\common\model\Users())->order('id', 'asc')->value('id');
    }
    if ($SOURCE_UID <= 0) {
        line(c('✗ 无可用 users 记录，无法造数据（请设置 TEST_SETTLE_UID）。', C_RED));
        exit(2);
    }
    // 字段存在性检查
    $one = $earn->limit(1)->find();
    if ($one && !array_key_exists('settle_status', $one->toArray())) {
        line(c('✗ finance_earnings 缺少 settle_status 字段，请先执行 sql/bonus_boss_incubate_config.sql。', C_RED));
        exit(2);
    }
} catch (\Throwable $e) {
    line(c('✗ 运行时/数据库初始化失败：' . $e->getMessage(), C_RED));
    exit(2);
}

/* ---- 工具函数 ---- */
$makeSource = function (int $uid, float $bonus, int $class, int $fromTag) use ($earn): int {
    return (int)$earn->insertGetId([
        'uid' => $uid,
        'username' => 'settle_test',
        'coin_id' => 1,
        'class' => $class,       // 1=推广佣金 / 2=增量佣金
        'amount' => $bonus,
        'rate' => 1,
        'finish' => $bonus,      // DayWage 以 finish 作为来源金额
        'about' => '结算测试来源',
        'from_uid' => $fromTag,
        'active' => 1,
        'settle_status' => 0,
        'create_time' => msectime(),
        'pass_time' => msectime(),
    ]);
};
$countDerived = function (int $fromUidSource) use ($earn): int {
    // 派生记录：帮扶佣金(7)/老板佣金(3)，from_uid=来源获奖者 uid
    return (int)$earn->where('class', 'in', [3, 7])
        ->where('from_uid', $fromUidSource)
        ->count();
};
$cleanup = function () use ($earn, $FROM_TAG, $SOURCE_UID) {
    // 清理来源测试记录
    $earn->where('from_uid', $FROM_TAG)->delete();
    // 清理由测试来源触发的派生记录（from_uid=SOURCE_UID 且为本测试造出的）
    $earn->where('class', 'in', [3, 7])->where('from_uid', $SOURCE_UID)
        ->where('about', 'in', ['帮扶佣金', '老板佣金'])
        ->where('create_time', '>=', msectime() - 5 * 60 * 1000)
        ->delete();
};

line(c('周期奖金结算防重复回归测试', C_BOLD . C_CYAN));
line(c('来源获奖者 uid=' . $SOURCE_UID . '  金额=' . $SOURCE_BONUS, C_YELLOW));

register_shutdown_function(function () use ($cleanup, $KEEP) {
    if (!$KEEP) { try { $cleanup(); } catch (\Throwable $ignore) {} }
});

$passed = 0; $total = 0;
$dayWage = new DayWage();

/* ---- 1. 造未结算来源记录并首次结算 ---- */
section('1. 首次结算：未结算来源被处理并置位');
$cleanup(); // 先清理残留
$srcId = $makeSource($SOURCE_UID, $SOURCE_BONUS, 1, $FROM_TAG);
$total++;
$ok = $srcId > 0;
$passed += assert_case('造来源记录(class=1,settle_status=0)', $ok, $ok ? "id={$srcId}" : '插入失败') ? 1 : 0;

$dayWage->startWage();

$row = $earn->where('id', $srcId)->find();
$total++;
$marked = $row && (int)$row['settle_status'] === 1 && !empty($row['settle_time']);
$passed += assert_case('来源记录被标记 settle_status=1 且写 settle_time', $marked,
    $marked ? 'ok' : ('settle_status=' . ($row['settle_status'] ?? 'null'))) ? 1 : 0;

$derivedAfterFirst = $countDerived($SOURCE_UID);

/* ---- 2. 重复触发：不重复结算 ---- */
section('2. 重复触发：已结算来源不再产生新派生记录（核心回归）');
$dayWage->startWage();
$dayWage->startWage(); // 连续多次，模拟按小时多次触发
$derivedAfterRepeat = $countDerived($SOURCE_UID);
$total++;
$noDup = $derivedAfterRepeat === $derivedAfterFirst;
$passed += assert_case('多次触发派生记录数不变', $noDup,
    "首次={$derivedAfterFirst} 多次后={$derivedAfterRepeat}") ? 1 : 0;

/* ---- 3. 新增未结算来源：仅新记录被结算 ---- */
section('3. 增量结算：仅新增未结算来源被处理');
$srcId2 = $makeSource($SOURCE_UID, $SOURCE_BONUS, 2, $FROM_TAG);
$dayWage->startWage();
$row2 = $earn->where('id', $srcId2)->find();
$total++;
$marked2 = $row2 && (int)$row2['settle_status'] === 1;
$passed += assert_case('新增来源(class=2)被标记结算', $marked2,
    $marked2 ? 'ok' : ('settle_status=' . ($row2['settle_status'] ?? 'null'))) ? 1 : 0;

// 首条历史记录仍只结算一次（settle_time 未被刷新为更晚——此处校验其 settle_status 仍为1即可）
$row1Again = $earn->where('id', $srcId)->find();
$total++;
$stillOne = $row1Again && (int)$row1Again['settle_status'] === 1;
$passed += assert_case('历史来源保持已结算(未被回退/重复)', $stillOne, $stillOne ? 'ok' : 'fail') ? 1 : 0;

/* ---- 报告 ---- */
section('测试报告');
line('  ' . str_repeat('-', 50));
$summary = sprintf('  合计 %d 项，通过 %d，失败 %d', $total, $passed, $total - $passed);
line($passed === $total ? c($summary . '  ✓ 全部通过', C_GREEN) : c($summary . '  ✗ 存在失败', C_RED));

exit($passed === $total ? 0 : 1);
