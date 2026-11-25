<?php
/**
 * GiftBurnRepairService 临时执行脚本（CLI）
 * ---------------------------------------------------------------------------
 * 复用 webman 运行时引导，调用 app\common\service\GiftBurnRepairService
 * 查询历史"占比烧伤"记录并生成修补 SQL 脚本。
 *
 * 用法（在项目根目录执行）：
 *   php tests/gift_burn_repair_run.php <start> <end> [--include-credited]
 *
 * 参数说明：
 *   start / end 查询时间范围（闭区间），支持：
 *     - 日期字符串（Y-m-d，start 按当天 00:00:00、end 按当天 23:59:59.999）
 *     - 毫秒时间戳（13 位数字）
 *   --include-credited 是否包含已入账(active=1)记录的冲正修补（默认不包含，仅修补未入账记录）
 *
 * 示例：
 *   php tests/gift_burn_repair_run.php 2025-01-01 2025-06-30
 *   php tests/gift_burn_repair_run.php 2025-01-01 2025-06-30 --include-credited
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/vendor/autoload.php';
// 完整框架引导：加载 .env、database 等全部配置与全局函数（sysConfig / msectime / add / sub 等）
require_once $projectRoot . '/support/bootstrap.php';

use app\common\service\GiftBurnRepairService;

$args = array_slice($argv, 1);
$includeCredited = in_array('--include-credited', $args, true);
$args = array_values(array_filter($args, static fn ($a) => $a !== '--include-credited'));

if (count($args) < 2) {
    fwrite(STDERR, "用法: php tests/gift_burn_repair_run.php <start> <end> [--include-credited]\n");
    fwrite(STDERR, "  start/end: Y-m-d（按当天起止）或毫秒时间戳\n");
    exit(2);
}

/**
 * 解析起始时间：日期字符串按当天 00:00:00，数字按毫秒时间戳原样
 */
$parseStart = static function (string $v): int {
    if (ctype_digit($v)) {
        return (int)$v;
    }
    $ts = strtotime($v . ' 00:00:00');
    if ($ts === false) {
        throw new \InvalidArgumentException("无法解析起始时间: {$v}");
    }
    return $ts * 1000;
};

/**
 * 解析结束时间：日期字符串按当天 23:59:59.999，数字按毫秒时间戳原样
 */
$parseEnd = static function (string $v): int {
    if (ctype_digit($v)) {
        return (int)$v;
    }
    $ts = strtotime($v . ' 23:59:59');
    if ($ts === false) {
        throw new \InvalidArgumentException("无法解析结束时间: {$v}");
    }
    return ($ts + 1) * 1000 - 1;
};

try {
    $startMs = $parseStart($args[0]);
    $endMs = $parseEnd($args[1]);
} catch (\InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

if ($endMs < $startMs) {
    fwrite(STDERR, "结束时间不能早于起始时间\n");
    exit(2);
}

$svc = new GiftBurnRepairService($startMs, $endMs, $includeCredited);
$result = $svc->buildRepairSql();
$summary = $result['summary'];

echo "=== 礼包占比烧伤历史修补统计 ===\n";
echo "时间范围: " . date('Y-m-d H:i:s', (int)($startMs / 1000)) . " ~ "
    . date('Y-m-d H:i:s', (int)($endMs / 1000)) . "\n";
echo "候选记录总数: {$summary['total']}\n";
echo "  字段修正 UPDATE: {$summary['patched_update']}\n";
echo "  资金冲正 SQL: {$summary['patched_reversal']}\n";
echo "  跳过(无需修补): {$summary['skipped']}\n";
echo "  校验失败: {$summary['invalid']}\n";

foreach ($result['invalid'] as $bad) {
    echo "  [校验失败] id={$bad['id']} uid={$bad['uid']} class={$bad['class']} {$bad['reason']}\n";
}
foreach ($result['skipped'] as $skip) {
    echo "  [跳过] id={$skip['id']} uid={$skip['uid']} class={$skip['class']} active={$skip['active']} {$skip['reason']}\n";
}

if (empty($result['update_sql']) && empty($result['reversal_sql'])) {
    echo "无修补 SQL 生成。\n";
    exit(0);
}

$sqlDir = $projectRoot . '/sql';
if (!is_dir($sqlDir)) {
    fwrite(STDERR, "目录不存在: {$sqlDir}\n");
    exit(1);
}
$outFile = $sqlDir . '/patch_gift_burn_repair_' . date('Ymd_His') . '.sql';
$handle = fopen($outFile, 'w');
if ($handle === false) {
    fwrite(STDERR, "无法写入文件: {$outFile}\n");
    exit(1);
}

fwrite($handle, "-- ============================================================\n");
fwrite($handle, "-- 礼包占比烧伤历史修补 SQL（由 GiftBurnRepairService 自动生成）\n");
fwrite($handle, "-- 时间范围: " . date('Y-m-d H:i:s', (int)($startMs / 1000)) . " ~ "
    . date('Y-m-d H:i:s', (int)($endMs / 1000)) . "\n");
fwrite($handle, "-- 生成时间: " . date('Y-m-d H:i:s') . "\n");
fwrite($handle, "-- 统计: 候选 {$summary['total']} / UPDATE {$summary['patched_update']}"
    . " / 冲正 {$summary['patched_reversal']} / 跳过 {$summary['skipped']} / 非法 {$summary['invalid']}\n");
fwrite($handle, "-- 注意: [A] 字段修正 UPDATE 不涉及资金变动，可直接执行；\n");
fwrite($handle, "--       [B] 冲正段涉及资金扣回，执行前务必人工核对余额！\n");
fwrite($handle, "-- ============================================================\n\n");

if (!empty($result['update_sql'])) {
    fwrite($handle, "-- [A] 记录字段修正（不涉及资金，安全）\n");
    foreach ($result['update_sql'] as $sql) {
        fwrite($handle, $sql . "\n");
    }
    fwrite($handle, "\n");
}
if (!empty($result['reversal_sql'])) {
    fwrite($handle, "-- [B] 多入账冲正（资金操作，人工核对后执行）\n");
    foreach ($result['reversal_sql'] as $sql) {
        fwrite($handle, $sql . "\n");
    }
    fwrite($handle, "\n");
}

fclose($handle);
echo "\n修补 SQL 已输出至: {$outFile}\n";
