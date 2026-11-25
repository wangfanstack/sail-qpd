<?php
/**
 * 对账判定逻辑单测（②段本地账 + ④段状态-账务一致性）
 *
 * 运行：php tests/huifu_reconcile_test.php
 * 退出码：0 全通过；1 有失败
 *
 * 只测纯函数 localDiffs()：不连库、不发请求、不写台账。
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use app\command\HuifuReconcile;

$fail = 0;
$total = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $fail, $total;
    $total++;
    if (!$ok) {
        $fail++;
    }
    printf("%s %s%s\n", $ok ? 'PASS' : 'FAIL', $name, ($ok || $detail === '') ? '' : ' → ' . $detail);
}

$cmd = (new ReflectionClass(HuifuReconcile::class))->newInstanceWithoutConstructor();

/** 单据 + 流水聚合 → 差异列表 */
function diffs(object $cmd, array $row, array $water): array
{
    return $cmd->localDiffs($row, $water);
}

$base = ['id' => 1, 'order_sn' => 'T1', 'amount' => '10.00', 'finish' => '10.00', 'active' => 1, 'remit_status' => 5];
$okWater = ['out_cnt' => 1, 'out_sum' => -10.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0];

echo "===== ① 正常单 ====\n";
$d = diffs($cmd, $base, $okWater);
check('状态5 + 1条出账 + active=1 → 0 条差异', $d === [], json_encode($d, JSON_UNESCAPED_UNICODE));

echo "\n===== ② 本地账（出账流水）=====\n";
$d = diffs($cmd, $base, ['out_cnt' => 0, 'out_sum' => 0.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0]);
check('缺少出账流水 → 1 条', count($d) === 1 && $d[0][0] === HuifuReconcile::DIFF_LOCAL, json_encode($d, JSON_UNESCAPED_UNICODE));

$d = diffs($cmd, $base, ['out_cnt' => 2, 'out_sum' => -20.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0]);
check('出账流水重复 → 报 1 条', count($d) === 1, json_encode($d, JSON_UNESCAPED_UNICODE));

$d = diffs($cmd, $base, ['out_cnt' => 1, 'out_sum' => -9.99, 'cancel_cnt' => 0, 'cancel_sum' => 0.0]);
check('出账金额不符 → DIFF_AMOUNT', count($d) === 1 && $d[0][0] === HuifuReconcile::DIFF_AMOUNT, json_encode($d, JSON_UNESCAPED_UNICODE));

echo "\n===== ③ 状态-账务一致性 ====\n";
$row0 = $base;
$row0['remit_status'] = 0;
$row0['active'] = 0;
$d = diffs($cmd, $row0, ['out_cnt' => 1, 'out_sum' => -10.0, 'cancel_cnt' => 1, 'cancel_sum' => 10.0]);
check('状态0 却有退回流水 → 报「未打款却退钱」', count($d) === 1
    && mb_strpos($d[0][2], '不该有退回流水') !== false, json_encode($d, JSON_UNESCAPED_UNICODE));

$row6 = $base;
$row6['remit_status'] = 6;
$row6['active'] = 0;
$d = diffs($cmd, $row6, ['out_cnt' => 1, 'out_sum' => -10.0, 'cancel_cnt' => 1, 'cancel_sum' => 10.0]);
check('状态6 有退回流水 → 报差异（防双退）', count($d) === 1, json_encode($d, JSON_UNESCAPED_UNICODE));

$row6b = $row6;
$d = diffs($cmd, $row6b, ['out_cnt' => 0, 'out_sum' => 0.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0]);
check('状态6 无出账流水 → 报差异', count($d) === 1, json_encode($d, JSON_UNESCAPED_UNICODE));

$row3 = $base;
$row3['remit_status'] = 3;
$row3['active'] = 2;
$d = diffs($cmd, $row3, ['out_cnt' => 1, 'out_sum' => -10.0, 'cancel_cnt' => 1, 'cancel_sum' => 10.0]);
check('状态3 + 1条退回 + active=2 → 0 条差异', $d === [], json_encode($d, JSON_UNESCAPED_UNICODE));

$d = diffs($cmd, $row3, ['out_cnt' => 1, 'out_sum' => -10.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0]);
check('状态3 无退回流水 → 报差异', count($d) === 1, json_encode($d, JSON_UNESCAPED_UNICODE));

$row5 = $base;
$row5['active'] = 0;
$d = diffs($cmd, $row5, $okWater);
check('状态5 但 active=0 → 报差异', count($d) === 1, json_encode($d, JSON_UNESCAPED_UNICODE));

echo "\n===== 汇总 =====\n";
printf("断言 %d 项，失败 %d 项\n", $total, $fail);
exit($fail === 0 ? 0 : 1);
