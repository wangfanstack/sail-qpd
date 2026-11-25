<?php
/**
 * 自动审核限额判定单测（system_config_withdraw.with_auto_max）
 *
 * 被测：WithdrawService::autoNeedsManual(string $amount, string $autoMax): bool
 *   仅汇付通道调用；口径为提币数额 amount；<=0/未配置 = 不限制；等于上限仍自动。
 *
 * 运行：php tests/huifu_auto_max_test.php
 * 退出码：0 全通过；1 有失败
 */

require dirname(__DIR__) . '/vendor/autoload.php';

// 复刻 app/functions.php 的金额比较（webman 环境由框架加载）
if (!function_exists('comp')) {
    function comp($left, $right, int $scale = 4): int
    {
        return bccomp((string)$left, (string)$right, $scale);
    }
}

use app\api\service\finance\WithdrawService;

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

$svc = (new ReflectionClass(WithdrawService::class))->newInstanceWithoutConstructor();

echo "===== 1) 上限内（自动打款）=====\n";
check('0.02 / 0.03 → 自动', $svc->autoNeedsManual('0.02', '0.03') === false);
check('0.00 / 0.03 → 自动', $svc->autoNeedsManual('0.00', '0.03') === false);
check('0.0299 / 0.03 → 自动', $svc->autoNeedsManual('0.0299', '0.03') === false);

echo "\n===== 2) 恰好等于上限（仍自动）=====\n";
check('0.03 / 0.03 → 自动（等于不算超）', $svc->autoNeedsManual('0.03', '0.03') === false);
check('100.0000 / 100 → 自动', $svc->autoNeedsManual('100.0000', '100') === false);

echo "\n===== 3) 超出上限（转人工）=====\n";
check('0.031 / 0.03 → 转人工', $svc->autoNeedsManual('0.031', '0.03') === true);
check('1.00 / 0.03 → 转人工', $svc->autoNeedsManual('1.00', '0.03') === true);
check('100.0001 / 100 → 转人工（4 位精度）', $svc->autoNeedsManual('100.0001', '100') === true);

echo "\n===== 4) 未配置 / 非正数（视为不限制）=====\n";
check('0.02 / 0 → 不限制', $svc->autoNeedsManual('0.02', '0') === false);
check('1.00 / 0 → 不限制', $svc->autoNeedsManual('1.00', '0') === false);
check('1.00 / "" → 不限制', $svc->autoNeedsManual('1.00', '') === false);
check('1.00 / -1 → 不限制', $svc->autoNeedsManual('1.00', '-1') === false);
check('1.00 / 0.0000 → 不限制', $svc->autoNeedsManual('1.00', '0.0000') === false);

echo "\n===== 5) 线上真实配置（with_auto_max=0.03）=====\n";
foreach ([['0.02', false], ['0.03', false], ['0.04', true], ['1.00', true]] as [$amt, $want]) {
    check("提现 {$amt} 元 → " . ($want ? '转人工' : '自动'), $svc->autoNeedsManual($amt, '0.0300') === $want);
}

echo "\n===== 汇总 =====\n";
printf("断言 %d 项，失败 %d 项\n", $total, $fail);
exit($fail === 0 ? 0 : 1);
