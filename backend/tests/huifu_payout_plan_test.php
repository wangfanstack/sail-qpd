<?php
/**
 * 汇付提现核心决策逻辑单测（方案 §11.1 用例 37~41 的可执行版本）
 *
 * 覆盖：结果判定（S/P/F/re_exchange）、查单三项校验、错误分类、
 *       resp_business 解析、签名原文递归、状态机白名单。
 *
 * 运行：php tests/huifu_payout_plan_test.php
 * 退出码：0 全通过；1 有失败
 *
 * 特点：不连汇付、不发请求、不写库——全部是纯函数/常量断言，可放进 CI。
 */

require dirname(__DIR__) . '/vendor/autoload.php';

// 复刻 app/functions.php 的金额比较（webman 环境下由框架加载，CLI 单测需自备）
if (!function_exists('comp')) {
    function comp($left, $right, int $scale = 4): int
    {
        return bccomp((string)$left, (string)$right, $scale);
    }
}

use app\common\service\finance\HuifuWithdrawService;
use app\common\service\finance\WithdrawAccountService;
use app\common\service\huifu\HuifuErrorMapper;
use app\common\service\huifu\HuifuService;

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

/** 无构造实例（避免初始化汇付配置与队列） */
function bare(string $class): object
{
    return (new ReflectionClass($class))->newInstanceWithoutConstructor();
}
function invoke(object $obj, string $method, array $args)
{
    $m = (new ReflectionClass($obj))->getMethod($method);
    $m->setAccessible(true);
    return $m->invokeArgs($obj, $args);
}

$wd = bare(HuifuWithdrawService::class);
$ac = bare(WithdrawAccountService::class);
$hf = bare(HuifuService::class);

echo "===== 1) 余额支付结果判定（payResultPlan）=====\n";
$cases = [
    ['S', ['trans_stat' => 'S'], 'success'],
    ['P', ['trans_stat' => 'P'], 'skip'],
    ['空', [], 'skip'],
    ['C', ['trans_stat' => 'C'], 'manual'],
    ['F', ['trans_stat' => 'F'], 'failed'],
];
foreach ($cases as [$label, $data, $want]) {
    $plan = $wd->payResultPlan($data);
    check("pay {$label} → {$want}", $plan['action'] === $want, 'got ' . $plan['action']);
}

echo "\n===== 2) 取现结果判定（cashResultPlan，含 re_exchange）=====\n";
$cases = [
    ['S', ['trans_status' => 'S'], 'success'],
    ['P', ['trans_status' => 'P'], 'skip'],
    ['空', [], 'skip'],
    ['F+已退汇', ['trans_status' => 'F', 're_exchange' => 'Y'], 'failed'],
    ['F+未退汇', ['trans_status' => 'F', 're_exchange' => ''], 'manual'],
    ['F+退汇N', ['trans_status' => 'F', 're_exchange' => 'N'], 'manual'],
];
foreach ($cases as [$label, $data, $want]) {
    $plan = $wd->cashResultPlan($data);
    check("cash {$label} → {$want}", $plan['action'] === $want, 'got ' . $plan['action']);
}

echo "\n===== 3) 取现查单三项校验（cashQueryMatched）=====\n";
$row = [
    'id' => 1, 'cash_req_seq_id' => 'C1', 'cash_hf_seq_id' => 'HF1',
    'finish' => '10.00', 'retry_times' => 0,
];
$cases = [
    ['流水一致', ['org_req_seq_id' => 'C1', 'cash_amt' => '10.00'], true],
    ['流水不符', ['org_req_seq_id' => 'C9', 'cash_amt' => '10.00'], false],
    ['金额不符', ['org_req_seq_id' => 'C1', 'cash_amt' => '9.99'], false],
    ['全局流水不符', ['org_hf_seq_id' => 'HF9', 'cash_amt' => '10.00'], false],
    ['空值跳过校验', [], true],
];
foreach ($cases as [$label, $data, $want]) {
    $got = invoke($wd, 'cashQueryMatched', [$row, $data]);
    check("查单校验 {$label}", $got === $want, 'got ' . var_export($got, true));
}

echo "\n===== 4) 错误分类（HuifuErrorMapper）=====\n";
$cases = [
    ['20000000', '重复交易', 'cash', HuifuErrorMapper::CLASS_DUPLICATE],
    ['', '账户可用余额不足', 'cash', HuifuErrorMapper::CLASS_RECOVERABLE],
    ['90000000', '部分成功', 'cash', HuifuErrorMapper::CLASS_UNCERTAIN],
    ['22000004', '暂未开通取现权限', 'cash', HuifuErrorMapper::CLASS_CONFIG],
    ['22000005', '取现卡序列号信息不存在', 'cash', HuifuErrorMapper::CLASS_FATAL],
    ['22000005', '手续费费率未配置', 'cash', HuifuErrorMapper::CLASS_CONFIG],
    ['11000000', '访问限制权限', 'cash', HuifuErrorMapper::CLASS_CONFIG],
    ['', '卡号与户名不符', 'cash', HuifuErrorMapper::CLASS_FATAL],
    ['', '未知错误', 'pay', HuifuErrorMapper::CLASS_RECOVERABLE],
    ['23000003', '分账金额总和必须等于交易金额', 'pay', HuifuErrorMapper::CLASS_FATAL],
];
foreach ($cases as [$code, $desc, $biz, $want]) {
    $got = HuifuErrorMapper::classify($code, $desc, $biz);
    check("classify({$code},{$desc})", $got === $want, "got {$got} want {$want}");
}

echo "\n===== 5) resp_business 解析（bizCode）=====\n";
$cases = [
    ['[{"code":"S","type":"1"}]', 'S'],
    ['[{"code":"f","type":"1"}]', 'F'],
    ['', ''],
    ['not-json', ''],
];
foreach ($cases as [$raw, $want]) {
    $got = invoke($ac, 'bizCode', [$raw]);
    check('bizCode(' . ($raw === '' ? '空' : $raw) . ')', $got === $want, 'got ' . $got);
}

echo "\n===== 6) 签名原文（signContent 递归排序 + 递归剔空）=====\n";
$content = $hf->signContent([
    'b' => ['y' => '2', 'x' => '1'],
    'a' => '1',
    'empty' => '',
    'nul' => null,
]);
check('嵌套键递归升序', $content === '{"a":"1","b":{"x":"1","y":"2"}}', $content);
check('空值与 null 被剔除', strpos($content, 'empty') === false && strpos($content, 'nul') === false);

echo "\n===== 7) 状态机白名单 =====\n";
$allowed = (new ReflectionClass(HuifuWithdrawService::class))->getConstant('ALLOWED');
check('8 待重发仅允许从 1/4 进入', ($allowed[8] ?? []) === [1, 4], json_encode($allowed[8] ?? null));
check('5 已到账允许从 0/4/7/8 进入', ($allowed[5] ?? []) === [0, 4, 7, 8], json_encode($allowed[5] ?? null));
check('3 失败已退回允许从 0/1/6/7/8 进入', ($allowed[3] ?? []) === [0, 1, 6, 7, 8], json_encode($allowed[3] ?? null));
check('不存在 0 号目标状态以外的非法入口', !isset($allowed[0]), '0 不应作为目标状态');

echo "\n===== 汇总 =====\n";
printf("断言 %d 项，失败 %d 项\n", $total, $fail);
exit($fail === 0 ? 0 : 1);
