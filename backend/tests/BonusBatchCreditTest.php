<?php
/**
 * 老板佣金（class=3）统一一次性发放改造测试
 * ---------------------------------------------------------------------------
 * 目标：验证 DayWage::settleManageBonus 改造后（批量生成待入账记录 + 按用户一次性入账）
 * 与改造前的逐笔 entryBonus 路径在“结算结果”上完全一致，并验证新路径的特性与回滚/幂等。
 *
 * 覆盖场景：
 *   1. 等价性：同一老板、相同多来源基数，逐笔 entryBonus(old) vs 批量 creditUserManageBatch(new)
 *      最终 Σfinish / Σtop_fire / Σmain / Σrepurchase / user_total(income,has_bonus_limit) / 两币种余额 完全一致。
 *   2. 新路径 finance_water 每用户每币种仅 1 条（old 路径为每笔 1 条）。
 *   3. 批量生成阶段记录 active=0（待入账），入账后 active=1。
 *   4. 回滚：rollbackManageBatch 按持久化 main_amount/repurchase_amount 精确扣回余额与统计，记录置 active=3。
 *   5. 崩溃补偿幂等：creditPendingManage 仅处理 active=0 记录，重复调用不产生重复入账。
 *
 * 说明：默认使用项目配置数据库（config/thinkorm.php）。设置 TEST_SQLITE=1 则用内存 SQLite 并自建表，
 *      便于无 MySQL 环境校验逻辑。以打标 uid 跟踪，结束自动清理。
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\common\model\finance\FinanceEarnings;
use app\common\model\system\SystemCoin;
use app\common\model\user\UserRelation;
use app\common\model\user\UserTotal;
use app\common\model\Users;
use app\common\service\BonusService;
use app\queue\redis\fast\DayWage;
use think\facade\Db;

$projectRoot = dirname(__DIR__);

/* ---- 加载运行时 ---- */
require_once $projectRoot . '/vendor/autoload.php';
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}
if (!function_exists('res')) {
    require_once $projectRoot . '/app/functions.php';
}

$useSqlite = (bool)(getenv('TEST_SQLITE') ?: false) && extension_loaded('pdo_sqlite');
if ($useSqlite) {
    $sqliteFile = $projectRoot . '/tests/.test_runtime.sqlite';
    @unlink($sqliteFile);
    Db::setConfig([
        'default'     => 'mysql',
        'connections' => [
            'mysql' => [
                'type'     => 'sqlite',
                'database' => $sqliteFile,
                'prefix'   => '',
                'debug'    => false,
            ],
        ],
    ]);
    $createSql = [
        "CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, nick_name TEXT,
            level INTEGER DEFAULT 0, level_v INTEGER DEFAULT 0, is_distributor INTEGER DEFAULT 0,
            status INTEGER DEFAULT 1, active INTEGER DEFAULT 0, create_time INTEGER, update_time INTEGER
        )",
        "CREATE TABLE user_relation (
            uid INTEGER PRIMARY KEY, username TEXT, referral_id INTEGER, mark_area INTEGER, update_time INTEGER
        )",
        "CREATE TABLE user_total (
            uid INTEGER PRIMARY KEY, username TEXT, income REAL DEFAULT 0, wait_income REAL DEFAULT 0,
            income_today REAL DEFAULT 0, has_bonus_limit REAL DEFAULT 0, bonus_limit REAL DEFAULT 0
        )",
        "CREATE TABLE user_income (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, type INTEGER, income_date TEXT, amount REAL, create_time INTEGER
        )",
        "CREATE TABLE user_income_total (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, type INTEGER, amount REAL, create_time INTEGER
        )",
        "CREATE TABLE user_account (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, coin_id INTEGER,
            amount REAL DEFAULT 0, in_amount REAL DEFAULT 0, out_amount REAL DEFAULT 0, s_amount REAL DEFAULT 0, d_amount REAL DEFAULT 0
        )",
        "CREATE TABLE system_coin (
            id INTEGER PRIMARY KEY, name_en TEXT, places INTEGER DEFAULT 2
        )",
        "CREATE TABLE finance_earnings (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, from_uid INTEGER, class INTEGER, coin_id INTEGER,
            amount REAL, rate REAL, finish REAL, top_fire REAL, enter_fire REAL, about TEXT, other TEXT,
            active INTEGER, create_time INTEGER, pass_time INTEGER, main_amount REAL DEFAULT 0, repurchase_amount REAL DEFAULT 0
        )",
        "CREATE TABLE finance_water_cny (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, username TEXT, type_code TEXT, from_id INTEGER,
            from_uid INTEGER, from_name TEXT, is_fee INTEGER, about TEXT, class INTEGER, amount TEXT, balance REAL, create_time INTEGER
        )",
        "CREATE TABLE finance_water_repurchase (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, username TEXT, type_code TEXT, from_id INTEGER,
            from_uid INTEGER, from_name TEXT, is_fee INTEGER, about TEXT, class INTEGER, amount TEXT, balance REAL, create_time INTEGER
        )",
        "CREATE TABLE finance_water_point (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, username TEXT, type_code TEXT, from_id INTEGER,
            from_uid INTEGER, from_name TEXT, is_fee INTEGER, about TEXT, class INTEGER, amount TEXT, balance REAL, create_time INTEGER
        )",
        "CREATE TABLE user_water_type (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, coin_id INTEGER, types TEXT, create_time INTEGER
        )",
    ];
    foreach ($createSql as $s) {
        Db::execute($s);
    }
    // 种子币种（name_en 需与 AccountService 分表后缀一致）
    Db::table('system_coin')->insertAll([
        ['id' => 1, 'name_en' => 'cny', 'places' => 2],
        ['id' => 2, 'name_en' => 'point', 'places' => 2],
        ['id' => 3, 'name_en' => 'repurchase', 'places' => 2],
    ]);
} else {
    if (class_exists(\Webman\ThinkOrm\ThinkOrm::class)) {
        \Webman\ThinkOrm\ThinkOrm::start(null);
    }
    // 自供给：确保奖金流水分表与币种存在（仅建空表/补币种，幂等，不改动既有数据）
    $coinDefs = [[1, 'cny'], [2, 'point'], [3, 'repurchase']];
    foreach ($coinDefs as [$cid, $nameEn]) {
        $coin = Db::table('system_coin')->where('id', $cid)->field('id, name_en, places')->find();
        if (empty($coin)) {
            Db::table('system_coin')->insert(['id' => $cid, 'name_en' => $nameEn, 'places' => 2]);
            $coinName = $nameEn;
        } else {
            $coinName = $coin['name_en'];
        }
        $waterTable = 'finance_water_' . $coinName;
        try {
            Db::table($waterTable)->limit(1)->find();
        } catch (\Throwable $e) {
            Db::execute("CREATE TABLE IF NOT EXISTS `{$waterTable}` (
                id INT AUTO_INCREMENT PRIMARY KEY, uid INT, username VARCHAR(50), type_code VARCHAR(50),
                from_id INT, from_uid INT, from_name VARCHAR(50), is_fee TINYINT DEFAULT 0, about VARCHAR(200),
                class TINYINT DEFAULT 0, amount VARCHAR(50), balance DECIMAL(20,6) DEFAULT 0, create_time BIGINT
            )");
        }
    }
    try {
        Db::table('user_water_type')->limit(1)->find();
    } catch (\Throwable $e) {
        Db::execute("CREATE TABLE IF NOT EXISTS user_water_type (
            id INT AUTO_INCREMENT PRIMARY KEY, uid INT, coin_id INT, types TEXT, create_time BIGINT
        )");
    }
}

const C_RESET = "\033[0m", C_RED = "\033[31m", C_GREEN = "\033[32m", C_YELLOW = "\033[33m", C_CYAN = "\033[36m", C_BOLD = "\033[1m";
function c(string $t, string $color): string { return $color . $t . C_RESET; }
function line(string $t = ''): void { echo $t . PHP_EOL; }
function section(string $title): void { line(); line(c('▶ ' . $title, C_BOLD . C_CYAN)); }
function assert_case(string $name, bool $pass, string $detail): bool {
    line(sprintf('  [%s] %s  %s', $pass ? c('PASS', C_GREEN) : c('FAIL', C_RED), $name, $detail));
    return $pass;
}
function float_eq(float $a, float $b, float $eps = 1e-6): bool {
    return abs($a - $b) <= $eps;
}

/* ---- 前置：连接检查 ---- */
try {
    (new Users())->where('id', '>', 0)->count();
} catch (\Throwable $e) {
    line(c('✗ 运行时/数据库初始化失败：' . $e->getMessage(), C_RED));
    exit(2);
}

/* ---- 造数 / 清理工具 ---- */
$createdUids = [];
$seq = 0;
$runToken = substr(md5(uniqid('', true)), 0, 8); // 运行作用域令牌，避免 username 唯一键与历史残留冲突

$makeUser = function (string $suffix, float $initIncome = 0.0, float $bonusLimit = 0.0): int {
    global $createdUids, $seq, $runToken;
    $seq++;
    $uname = $runToken . '_BC_' . $suffix . '_' . $seq;
    $uid = (int)Db::table('users')->insertGetId([
        'username'   => $uname,
        'nick_name'  => $uname,
        'level'      => 2,
        'level_v'    => 2,
        'is_distributor' => 1,
        'status'     => 1,
        'active'     => 0,
        'create_time' => time(),
        'update_time' => time(),
    ]);
    Db::table('user_relation')->insert([
        'uid' => $uid, 'username' => $uname, 'referral_id' => 0, 'mark_area' => 0, 'update_time' => time(),
    ]);
    Db::table('user_total')->insert([
        'uid' => $uid, 'username' => $uname, 'income' => $initIncome, 'wait_income' => 0, 'income_today' => 0,
        'has_bonus_limit' => 0, 'bonus_limit' => $bonusLimit,
    ]);
    // 预建各币种账户行（account() 的余额 UPDATE 依赖已存在的行）
    foreach ([1, 2, 3] as $cid) {
        Db::table('user_account')->insert([
            'uid' => $uid, 'coin_id' => $cid,
            'amount' => 0, 'in_amount' => 0, 'out_amount' => 0, 's_amount' => 0, 'd_amount' => 0,
        ]);
    }
    $createdUids[] = $uid;
    return $uid;
};

$makeSource = function (string $suffix, int $referralId): int {
    global $createdUids, $seq, $runToken;
    $seq++;
    $uname = $runToken . '_SRC_' . $suffix . '_' . $seq;
    $uid = (int)Db::table('users')->insertGetId([
        'username'   => $uname,
        'nick_name'  => $uname,
        'level'      => 0,
        'level_v'    => 0,
        'is_distributor' => 0,
        'status'     => 1,
        'active'     => 0,
        'create_time' => time(),
        'update_time' => time(),
    ]);
    Db::table('user_relation')->insert([
        'uid' => $uid, 'username' => $uname, 'referral_id' => $referralId, 'mark_area' => 0, 'update_time' => time(),
    ]);
    $createdUids[] = $uid;
    return $uid;
};

$balance = function (int $uid, int $coinId): float {
    $row = Db::table('user_account')->where(['uid' => $uid, 'coin_id' => $coinId])->field('amount')->find();
    return $row ? (float)$row['amount'] : 0.0;
};

$earningAgg = function (int $uid): array {
    $row = (new FinanceEarnings())->where('uid', $uid)->where('class', 3)
        ->field('SUM(finish) as sf, SUM(top_fire) as stf, SUM(main_amount) as sm, SUM(repurchase_amount) as sr')
        ->find();
    $raw = $row ? $row->toArray() : ['sf' => 0, 'stf' => 0, 'sm' => 0, 'sr' => 0];
    return [
        'sf'  => (float)($raw['sf'] ?? 0),
        'stf' => (float)($raw['stf'] ?? 0),
        'sm'  => (float)($raw['sm'] ?? 0),
        'sr'  => (float)($raw['sr'] ?? 0),
    ];
};

$waterCount = function (int $uid, int $coinId): int {
    $coin = Db::table('system_coin')->where('id', $coinId)->field('name_en')->find();
    $suffix = $coin ? $coin['name_en'] : ('coin' . $coinId);
    return (int)Db::table('finance_water_' . $suffix)->where('uid', $uid)->count();
};

$cleanup = function () use (&$createdUids, $useSqlite, $projectRoot, $runToken) {
    if ($createdUids) {
        $ids = $createdUids;
        (new FinanceEarnings())->where('uid', 'in', $ids)->whereOr('from_uid', 'in', $ids)->delete();
        (new UserRelation())->where('uid', 'in', $ids)->delete();
        (new UserTotal())->where('uid', 'in', $ids)->delete();
        (new Users())->where('id', 'in', $ids)->delete();
        Db::table('user_account')->where('uid', 'in', $ids)->delete();
        foreach (['cny', 'repurchase', 'point'] as $suffix) {
            try { Db::table('finance_water_' . $suffix)->where('uid', 'in', $ids)->delete(); } catch (\Throwable $ignore) {}
        }
    }
    // 兜底：按运行令牌清理（防止中途崩溃未登记 uid 的残留）
    try {
        (new Users())->where('username', 'like', $runToken . '_%')->delete();
    } catch (\Throwable $ignore) {}
    if ($useSqlite) {
        @unlink($projectRoot . '/tests/.test_runtime.sqlite');
    }
};
register_shutdown_function(function () use ($cleanup) {
    try { $cleanup(); } catch (\Throwable $ignore) {}
});

line(c('老板佣金统一一次性发放改造测试' . ($useSqlite ? ' [SQLite 本地模式]' : ''), C_BOLD . C_CYAN));

$passed = 0; $total = 0;
$bs = new BonusService();

$cleanup(); // 先清理残留

/* =========================================================================
 * 场景 1：等价性（old 逐笔 entryBonus  vs  new 批量 creditUserManageBatch）
 * ========================================================================= */
section('1. 结算结果等价性：old 逐笔 vs new 批量');

// 同一老板初始态（income 较高以触发复销；bonus_limit 较低以触发封顶烧伤）
$initIncome = 100000.0;
$bonusLimit = 5.0;
$bossOld = $makeUser('old', $initIncome, $bonusLimit);
$bossNew = $makeUser('new', $initIncome, $bonusLimit);

// 5 个来源用户，每个给老板产生 3 元老板佣金（amount=3）
$srcUids = [];
for ($i = 1; $i <= 5; $i++) {
    $srcUids[] = $makeSource('m' . $i, $bossOld); // referral 仅用于贴近真实，逻辑走直接调用
}

// --- old 路径：逐笔 entryBonus（还原生产 sendDerivedBonus 的封顶烧伤逻辑，保证对照公平）---
$limitBei = (sysConfig('bonus')['limit_bei'] ?? 1);
$blOld = (float)(new UserTotal())->where('uid', $bossOld)->value('bonus_limit');
$runHbl = 0.0;
foreach ($srcUids as $src) {
    $amount = 3;
    $topFire = 0.0;
    if ($limitBei > 0) {
        $all = $amount + $runHbl;
        if ($all > $blOld) {
            $topFire = $all - $blOld;
        }
    }
    $bs->entryBonus([
        'uid' => $bossOld, 'username' => 'old', 'class' => 3, 'bonus' => $amount, 'top_fire' => $topFire,
        'about' => '老板佣金', 'from_uid' => $src, 'from_name' => 's', 'coin_id' => 1, 'active' => 1,
    ]);
    $runHbl += ($amount - $topFire);
}

// --- new 路径：批量生成 + 按用户一次性入账 ---
$pending = [];
foreach ($srcUids as $src) {
    $pending[] = [
        'uid' => $bossNew, 'username' => 'new', 'class' => 3, 'amount' => 3,
        'other' => '3×0.1', 'about' => '老板佣金', 'from_uid' => $src, 'from_name' => 's', 'coin_id' => 1,
    ];
}
$newRows = $bs->createPendingEarnings($pending);
$total++;
$okGen = count($newRows) === 5;
$passed += assert_case('批量生成 5 条待入账记录', $okGen, 'count=' . count($newRows)) ? 1 : 0;

// 生成阶段应全部 active=0
$active0 = (new FinanceEarnings())->where('uid', $bossNew)->where('class', 3)->where('active', 0)->count();
$total++;
$okPending = ((int)$active0 === 5);
$passed += assert_case('批量生成阶段记录均为 active=0（待入账）', $okPending, 'active0=' . $active0) ? 1 : 0;

$re = $bs->creditUserManageBatch($bossNew, $newRows);
$total++;
$okCredit = $re === true;
$passed += assert_case('批量入账 creditUserManageBatch 返回 true', $okCredit, 're=' . var_export($re, true)) ? 1 : 0;

// 入账后 active=1
$active1 = (new FinanceEarnings())->where('uid', $bossNew)->where('class', 3)->where('active', 1)->count();
$total++;
$okCredited = ((int)$active1 === 5);
$passed += assert_case('入账后记录均为 active=1', $okCredited, 'active1=' . $active1) ? 1 : 0;

// 等价性断言（配置无关：new 批量必须与 old 逐笔在“最终财务结果”上完全一致）
$oldAgg = $earningAgg($bossOld);
$newAgg = $earningAgg($bossNew);
$oldUt = (new UserTotal())->where('uid', $bossOld)->field('income, has_bonus_limit')->find()->toArray();
$newUt = (new UserTotal())->where('uid', $bossNew)->field('income, has_bonus_limit')->find()->toArray();

// 1) 跨路径等价：Σfinish / Σtop_fire（old 也会写入 top_fire；main/repurchase 列仅 new 填充，故用余额交叉校验）
$total++;
$okEq = float_eq($oldAgg['sf'], $newAgg['sf']) && float_eq($oldAgg['stf'], $newAgg['stf']);
$passed += assert_case('Σfinish / Σtop_fire 跨路径完全一致',
    $okEq, sprintf('old[s=%s,tf=%s] new[s=%s,tf=%s]',
        $oldAgg['sf'], $oldAgg['stf'], $newAgg['sf'], $newAgg['stf'])) ? 1 : 0;

// 2) user_total 等价
$total++;
$okUtEq = float_eq((float)$oldUt['income'], (float)$newUt['income']) && float_eq((float)$oldUt['has_bonus_limit'], (float)$newUt['has_bonus_limit']);
$passed += assert_case('user_total(income, has_bonus_limit) 完全一致',
    $okUtEq, sprintf('old[inc=%s,hbl=%s] new[inc=%s,hbl=%s]',
        $oldUt['income'], $oldUt['has_bonus_limit'], $newUt['income'], $newUt['has_bonus_limit'])) ? 1 : 0;

// 3) 余额等价（old 逐笔累计 == new 一次性入账）
$total++;
$okBalEq = float_eq($balance($bossOld, 1), $balance($bossNew, 1), 1e-4) && float_eq($balance($bossOld, 3), $balance($bossNew, 3), 1e-4);
$passed += assert_case('主账户 + 复销账户余额完全一致（new 一次性 == old 逐笔累计）',
    $okBalEq, sprintf('old[c1=%s,c3=%s] new[c1=%s,c3=%s]',
        $balance($bossOld, 1), $balance($bossOld, 3), $balance($bossNew, 1), $balance($bossNew, 3))) ? 1 : 0;

// 4) new 路径内部自洽：列汇总与余额一致（main 入主账户、repurchase 入复销账户）
$total++;
$okSelf = float_eq($newAgg['sm'], $balance($bossNew, 1), 1e-4) && float_eq($newAgg['sr'], $balance($bossNew, 3), 1e-4);
$passed += assert_case('new 路径内部自洽(main_amount==主账户余额, repurchase_amount==复销余额)',
    $okSelf, sprintf('sm=%s c1=%s | sr=%s c3=%s', $newAgg['sm'], $balance($bossNew, 1), $newAgg['sr'], $balance($bossNew, 3))) ? 1 : 0;

/* =========================================================================
 * 场景 2：finance_water 笔数（每用户每币种 1 条）
 * ========================================================================= */
section('2. finance_water 笔数：每用户每币种仅 1 条');

$total++;
$okWaterNewC1 = ($waterCount($bossNew, 1) === 1);
$passed += assert_case('new 主账户流水 = 1 条', $okWaterNewC1, 'count=' . $waterCount($bossNew, 1)) ? 1 : 0;

$total++;
$okWaterNewC3 = ($waterCount($bossNew, 3) === 1); // 复销>0 故 1 条
$passed += assert_case('new 复销账户流水 = 1 条', $okWaterNewC3, 'count=' . $waterCount($bossNew, 3)) ? 1 : 0;

$total++;
$okWaterOldC1 = ($waterCount($bossOld, 1) === 5); // old 每笔 1 条
$passed += assert_case('old 主账户流水 = 5 条（对照）', $okWaterOldC1, 'count=' . $waterCount($bossOld, 1)) ? 1 : 0;

/* =========================================================================
 * 场景 3：回滚（按用户批量）
 * ========================================================================= */
section('3. 回滚 rollbackManageBatch：按用户批量精确还原');

$balC1Before = $balance($bossNew, 1);
$balC3Before = $balance($bossNew, 3);

// 重新读取入账后的最新记录（main_amount/repurchase_amount 已回填），用于批量回滚
$creditedRows = (new FinanceEarnings())->where('uid', $bossNew)->where('class', 3)
    ->where('active', 1)->order('id', 'asc')->select()->toArray();
$total++;
$okFresh = count($creditedRows) === 5;
$passed += assert_case('回滚前读取到已入账记录(含拆分金额)', $okFresh, 'count=' . count($creditedRows)) ? 1 : 0;

$rbTotal = $bs->rollbackManageBatch($creditedRows);
$total++;
$okRbTotal = float_eq($rbTotal, $newAgg['sm'] + $newAgg['sr'], 1e-4); // 主+复销
$passed += assert_case('rollbackManageBatch 返回扣回合计 = Σmain+Σrepurchase', $okRbTotal, 'rb=' . $rbTotal . ' exp=' . ($newAgg['sm'] + $newAgg['sr'])) ? 1 : 0;

$total++;
$okRbBal = float_eq($balance($bossNew, 1), 0.0, 1e-4) && float_eq($balance($bossNew, 3), 0.0, 1e-4);
$passed += assert_case('回滚后主/复销账户余额精确扣回至 0', $okRbBal,
    sprintf('c1:%s->%s c3:%s->%s', $balC1Before, $balance($bossNew, 1), $balC3Before, $balance($bossNew, 3))) ? 1 : 0;

$total++;
$okRbStats = float_eq((float)(new UserTotal())->where('uid', $bossNew)->value('income'), $initIncome, 1e-4)
    && float_eq((float)(new UserTotal())->where('uid', $bossNew)->value('has_bonus_limit'), 0.0, 1e-4);
$passed += assert_case('回滚后 user_total(income, has_bonus_limit) 还原', $okRbStats,
    'income=' . (new UserTotal())->where('uid', $bossNew)->value('income') . ' hbl=' . (new UserTotal())->where('uid', $bossNew)->value('has_bonus_limit')) ? 1 : 0;

$total++;
$okRbActive = ((int)(new FinanceEarnings())->where('uid', $bossNew)->where('class', 3)->where('active', 3)->count() === 5);
$passed += assert_case('回滚后记录均置 active=3', $okRbActive, '') ? 1 : 0;

/* =========================================================================
 * 场景 4：崩溃补偿幂等（creditPendingManage 仅处理 active=0）
 * ========================================================================= */
section('4. 崩溃补偿幂等：重复调用不产生重复入账');

$bossR = $makeUser('recover', 0.0, 5.0);
$srcR = [];
for ($i = 1; $i <= 3; $i++) {
    $srcR[] = $makeSource('r' . $i, $bossR);
}
$pendingR = [];
foreach ($srcR as $src) {
    $pendingR[] = [
        'uid' => $bossR, 'username' => 'r', 'class' => 3, 'amount' => 3,
        'other' => '3×0.1', 'about' => '老板佣金', 'from_uid' => $src, 'from_name' => 's', 'coin_id' => 1,
    ];
}
$rowsR = $bs->createPendingEarnings($pendingR); // active=0 残留
$dw = new DayWage();
$dw->creditPendingManage(); // 首次补偿：应入账

$total++;
$okRecActive = ((int)(new FinanceEarnings())->where('uid', $bossR)->where('class', 3)->where('active', 1)->count() === 3);
$passed += assert_case('首次补偿后记录 active=1', $okRecActive, '') ? 1 : 0;

$balAfterFirst = $balance($bossR, 1);
$recAgg = $earningAgg($bossR);
$total++;
$okRecBal = float_eq($balAfterFirst, $recAgg['sm'], 1e-4); // 主账户余额 = Σmain（内部一致，配置无关）
$passed += assert_case('首次补偿后主账户余额 = Σmain', $okRecBal, 'bal=' . $balAfterFirst . ' sm=' . $recAgg['sm']) ? 1 : 0;

$dw->creditPendingManage(); // 再次补偿：应无任何 active=0，余额不变
$total++;
$okIdempotent = float_eq($balance($bossR, 1), $balAfterFirst);
$passed += assert_case('再次补偿余额不变（幂等）', $okIdempotent,
    sprintf('before=%s after=%s', $balAfterFirst, $balance($bossR, 1))) ? 1 : 0;

/* ---- 汇总 ---- */
line();
line(sprintf('结果：%s / %s 通过', $passed, $total));
if ($passed === $total) {
    line(c('✓ 全部通过', C_GREEN));
    exit(0);
} else {
    line(c('✗ 存在失败用例', C_RED));
    exit(1);
}
