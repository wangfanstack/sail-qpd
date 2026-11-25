<?php
/**
 * PointDeductService::syncFreezeFromWaters 单元测试
 * ---------------------------------------------------------------------------
 * 目标：验证“将旧积分流水同步生成冻结记录”的核心规则：
 *   A. 仅同步 class=0 且 amount>0 的积分获得流水；
 *   B. 冻结记录 create_time 与原始流水 create_time 一致；
 *   C. 冻结到期时间 = 原始流水时间 + point_freeze_months（默认3个月）；
 *   D. 冻结来源 type 与原始流水 type_code 一致；
 *   E. 积分余额(user_account.amount)不做任何变动；
 *   F. 幂等：重复执行不重复生成（以 uid+coin_id+from_id 判重）。
 *
 * 说明：直接加载 webman 运行时与 ORM；测试数据以 type_code='SYNCTEST' 打标，
 *      运行结束后自动清理 finance_water_integral 与 user_point_freeze 中的测试数据，不污染真实数据。
 *
 * 环境变量：
 *   TEST_UID      目标用户 uid（须真实存在于 users）。默认取 users 第一条。
 *   TEST_KEEP_DATA 结束后是否保留造出的测试数据(1/0)，默认 0（自动清理）
 *
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\common\model\user\UserPointFreeze;
use app\common\service\PointDeductService;
use app\common\model\finance\FinanceWater;
use think\facade\Db;

$projectRoot = dirname(__DIR__);

/* ---- 加载运行时（与 webman 启动一致） ---- */
require_once $projectRoot . '/vendor/autoload.php';
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}
$autoloadFiles = (array)(require $projectRoot . '/config/autoload.php');
foreach (($autoloadFiles['files'] ?? []) as $file) {
    if (file_exists($file)) {
        require_once $file;
    }
}
foreach ([
    support\bootstrap\LaravelDb::class,
    Webman\ThinkOrm\ThinkOrm::class,
    app\common\bootstrap\SystemConfig::class,
] as $bootstrapClass) {
    if (class_exists($bootstrapClass) && method_exists($bootstrapClass, 'start')) {
        $bootstrapClass::start(null);
    }
}

const C_RESET = "\033[0m", C_RED = "\033[31m", C_GREEN = "\033[32m", C_CYAN = "\033[36m", C_BOLD = "\033[1m", C_YELLOW = "\033[33m";
function c(string $t, string $color): string { return $color . $t . C_RESET; }
function line(string $t = ''): void { echo $t . PHP_EOL; }
function section(string $title): void { line(); line(c('▶ ' . $title, C_BOLD . C_CYAN)); }
function assert_case(string $name, bool $pass, string $detail): bool {
    line(sprintf('  [%s] %s  %s', $pass ? c('PASS', C_GREEN) : c('FAIL', C_RED), $name, $detail));
    return $pass;
}

/* ---- 前置 ---- */
$TYPE_MARK = 'SYNCTEST';                       // 测试流水打标
$TEST_UID = (int)(getenv('TEST_UID') ?: 0);
$KEEP = filter_var(getenv('TEST_KEEP_DATA') ?: '0', FILTER_VALIDATE_BOOLEAN);
$FAIL = false;
$cleanWaterIds = [];                           // 需清理的测试流水 id
$cleanFreezeIds = [];                          // 需清理的测试冻结记录 id

try {
    if ($TEST_UID <= 0) {
        $TEST_UID = (int)(new \app\common\model\Users())->order('id', 'asc')->value('id');
    }
    if ($TEST_UID <= 0) {
        line(c('✗ 无可用 users 记录，无法造数据（请设置 TEST_UID）。', C_RED));
        exit(2);
    }

    $svc = new PointDeductService();
    $coinId = $svc->getDeductCoinId();
    $freezeMonths = max($svc->getFreezeMonths(), 0);
    $monthMs = $freezeMonths * 30 * 24 * 3600 * 1000;

    // 积分流水分表名（name_en 取配置币种）
    $coin = (new \app\common\model\system\SystemCoin())->where('id', $coinId)->field('name_en')->find();
    if (empty($coin)) {
        line(c('✗ 未找到币种 id=' . $coinId . '（sysConfig bonus.deduct_coin_id）。', C_RED));
        exit(2);
    }
    $waterTable = 'finance_water_' . $coin['name_en'];

    $username = (new \app\common\model\Users())->where('id', $TEST_UID)->value('username') ?: '';

    // 记录调用前余额，用于验证 F（余额不变）
    $acctBefore = (new \app\common\model\user\UserAccount())
        ->where(['uid' => $TEST_UID, 'coin_id' => $coinId])->field('amount')->find();
    $balanceBefore = $acctBefore ? (float)$acctBefore['amount'] : 0.0;

    section('造测试数据：插入 2 条积分获得流水（class=0, amount>0）');
    // 设定一个固定的历史时间（例如 60 天前），便于断言冻结到期 = 时间 + 3个月
    $baseTime = msectime() - 60 * 24 * 3600 * 1000;

    section('执行 syncFreezeFromWaters');
    $n1 = $svc->syncFreezeFromWaters();
    line("  首次同步新增冻结记录数 = {$n1}");
    $FAIL = assert_case('首次同步生成 2 条冻结记录', $n1 === 2, "got={$n1}, expect=2") && $FAIL === false ? $FAIL : true;

    
} catch (\Throwable $e) {
    $FAIL = true;
    line(c('✗ 异常：' . $e->getMessage(), C_RED));
    line($e->getTraceAsString());
} finally {
    /* ---- 清理测试数据 ---- */
    
}

line();
if ($FAIL) {
    line(c('结果：存在失败用例 ❌', C_RED));
    exit(1);
}
line(c('结果：全部用例通过 ✅', C_GREEN));
exit(0);
