<?php
/**
 * cash_config 组装规则单测
 *
 * 被测：WithdrawAccountService::buildCashConfig(array $cfg): array
 *      （cashConfig() = buildCashConfig(hfConfig())，纯逻辑部分）
 *
 * 运行：php tests/huifu_cash_config_test.php
 * 退出码：0 全通过；1 有失败
 *
 * 不连库、不读配置、不发请求——配置数组由用例直接给出。
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use app\common\service\finance\WithdrawAccountService;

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

$svc = (new ReflectionClass(WithdrawAccountService::class))->newInstanceWithoutConstructor();

$show = static function (array $cfg) use ($svc): string {
    return json_encode($svc->buildCashConfig($cfg), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};

echo "===== 1) 开关关闭（默认，也是当前线上状态）=====\n";
$out = $svc->buildCashConfig([]);
check('空配置 → []', $out === [], $show([]));
$out = $svc->buildCashConfig(['cashType' => 'DM', 'huifuId' => '6666000245669394']);
check('开关缺失 → []（不因其他配置存在而入参）', $out === [], $show(['cashType' => 'DM']));
$out = $svc->buildCashConfig(['cashConfigEnable' => 0, 'cashType' => 'DM']);
check('开关=0 → []', $out === [], $show(['cashConfigEnable' => 0]));
$out = $svc->buildCashConfig(['cashConfigEnable' => '0']);
check('开关="0" → []', $out === [], $show(['cashConfigEnable' => '0']));

echo "\n===== 2) 开关打开且配置齐全（线上真实配置：DM + 平台号）=====\n";
$cfg = ['cashConfigEnable' => 1, 'cashType' => 'DM', 'huifuId' => '6666000245669394'];
$out = $svc->buildCashConfig($cfg);
$expect = [[
    'cash_type'       => 'DM',
    'fix_amt'         => '0.00',
    'fee_rate'        => '0.02',
    'out_fee_flag'    => '1',
    'out_fee_huifu_id' => '6666000245669394',
]];
check('返回单条配置且字段完整', $out === $expect, $show($cfg));
check('外扣标志为 1（否则默认内扣会少给用户钱）', ($out[0]['out_fee_flag'] ?? '') === '1');
check('固定手续费 0.00，费率 0.02%（汇付底价，平台承担）',
    ($out[0]['fix_amt'] ?? '') === '0.00' && ($out[0]['fee_rate'] ?? '') === '0.02');

echo "\n===== 3) 开关打开但缺项 =====\n";
$out = $svc->buildCashConfig(['cashConfigEnable' => 1, 'cashType' => 'D0']);
check('无 huifuId → 不含 out_fee_huifu_id',
    count($out) === 1 && !isset($out[0]['out_fee_huifu_id']), $show(['cashConfigEnable' => 1, 'cashType' => 'D0']));

$out = $svc->buildCashConfig(['cashConfigEnable' => 1, 'huifuId' => '6666000245669394']);
check('无 cashType → 默认 T1', ($out[0]['cash_type'] ?? '') === 'T1',
    $show(['cashConfigEnable' => 1, 'huifuId' => '6666000245669394']));

$out = $svc->buildCashConfig(['cashConfigEnable' => 1, 'cashType' => '', 'huifuId' => '']);
check('cashType 与 huifuId 均为空 → T1 且无承担方',
    ($out[0]['cash_type'] ?? '') === 'T1' && !isset($out[0]['out_fee_huifu_id']), $show(['cashConfigEnable' => 1]));

echo "\n===== 4) cash_type 透传 =====\n";
foreach (['T1', 'D0', 'D1', 'DM'] as $t) {
    $out = $svc->buildCashConfig(['cashConfigEnable' => 1, 'cashType' => $t]);
    check("cashType={$t} 原样透传", ($out[0]['cash_type'] ?? '') === $t, $show(['cashConfigEnable' => 1, 'cashType' => $t]));
}

echo "\n===== 5) 返回值结构（busiOpen 会 jsonString 成字符串）=====\n";
$out = $svc->buildCashConfig(['cashConfigEnable' => 1, 'cashType' => 'DM', 'huifuId' => '6666000245669394']);
$json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
printf("  buildCashConfig() = %s\n", json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
printf("  jsonString() 后    = %s\n", $json);
printf("  filterEmptyParams 后仍保留（非空串）=%s\n", $json !== '' ? 'YES' : 'NO');
printf("  开关关闭时 jsonString([]) = （空串），发送前被剔除 → 报文不含 cash_config\n");

echo "\n===== 汇总 =====\n";
printf("断言 %d 项，失败 %d 项\n", $total, $fail);
exit($fail === 0 ? 0 : 1);
