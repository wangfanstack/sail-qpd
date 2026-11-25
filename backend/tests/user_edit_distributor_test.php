<?php
/**
 * 用户编辑页：分销员 / 市场分配 / 老板升级逻辑测试
 * ---------------------------------------------------------------------------
 * 目标：验证 UsersService::edit 的后台会员等级设置逻辑：
 *   1. 市场顺序分配：推荐人下无市场→市场1、有1个→市场2、>=2个→市场3。
 *   2. 仅未成为分销员时可设为分销员；已是分销员再选分销员 → 拒绝(fail)。
 *   3. 为推荐人发展出市场1与市场2后，推荐人自动升级为老板(level_v=2)，
 *      且 user_upgrade 表写入级别变动记录(about=分销员市场布局达成自动升老板)。
 *   4. 直接设为老板(level=2)时同步置 is_distributor=1、level_v=2。
 *   5. 设为注册会员(level=0)对普通用户生效(is_distributor=0)。
 *   6. 全程不触发任何奖金计算(finance_earnings 无新增记录)。
 *
 * 说明：直接加载 webman 运行时与 ORM。默认使用项目配置的数据库（config/thinkorm.php，
 *      即 .env 中的 DB_HOST）；若设置环境变量 TEST_SQLITE=1，则自动改用内存/文件
 *      SQLite 并建好本测试所需的 4 张表，便于无 MySQL 环境时本地验证逻辑。
 *      以打标 uid 跟踪，测试结束后自动清理，避免污染真实数据。
 *
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\admin\model\user\UserRelation;
use app\admin\model\user\UserUpgrade;
use app\admin\model\Users;
use app\admin\service\UsersService;
use app\common\model\finance\FinanceEarnings;
use think\facade\Db;

$projectRoot = dirname(__DIR__);

/* ---- 加载运行时 ---- */
require_once $projectRoot . '/vendor/autoload.php';
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}
// 独立运行脚本时，框架不会自动加载 app/functions.php，手动补齐助手函数（如 res()/msectime()）
if (!function_exists('res')) {
    require_once $projectRoot . '/app/functions.php';
}

$useSqlite = (bool)(getenv('TEST_SQLITE') ?: false) && extension_loaded('pdo_sqlite');
if ($useSqlite) {
    // 本地无 MySQL 时，使用 SQLite 文件库并建好所需表，验证业务逻辑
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
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT, nick_name TEXT, mobile TEXT, email TEXT,
            level INTEGER DEFAULT 0, level_v INTEGER DEFAULT 0,
            is_distributor INTEGER DEFAULT 0, status INTEGER DEFAULT 1,
            active INTEGER DEFAULT 0, create_time INTEGER, update_time INTEGER,
            del_time INTEGER
        )",
        "CREATE TABLE user_relation (
            uid INTEGER PRIMARY KEY, username TEXT, referral_id INTEGER,
            referral_name TEXT, dai INTEGER, re_path TEXT, re_num INTEGER DEFAULT 0,
            re_team_num INTEGER DEFAULT 0, re_act_num INTEGER DEFAULT 0,
            re_act_team_num INTEGER DEFAULT 0, is_max INTEGER DEFAULT 0,
            max_site_uid INTEGER DEFAULT 0, max_site_amount REAL DEFAULT 0,
            network_time INTEGER DEFAULT 0, mark_area INTEGER DEFAULT 0,
            mark_change INTEGER DEFAULT 0, mark_change_time INTEGER,
            update_time INTEGER, del_time INTEGER
        )",
        "CREATE TABLE user_upgrade (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, username TEXT,
            mobile TEXT, email TEXT, type INTEGER DEFAULT 0, level INTEGER DEFAULT 0,
            hlevel INTEGER DEFAULT 0, act_type INTEGER DEFAULT 0, act_uid TEXT,
            about TEXT, create_time INTEGER, update_time INTEGER, del_time INTEGER
        )",
        "CREATE TABLE finance_earnings (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, from_uid INTEGER,
            class INTEGER, coin_id INTEGER, amount REAL, rate REAL, finish REAL,
            about TEXT, active INTEGER, create_time INTEGER, pass_time INTEGER
        )",
    ];
    foreach ($createSql as $s) {
        Db::execute($s);
    }
} else {
    if (class_exists(\Webman\ThinkOrm\ThinkOrm::class)) {
        \Webman\ThinkOrm\ThinkOrm::start(null);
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

$makeUser = function (string $suffix, int $referralId, int $markArea = 0, int $isDist = 0, int $levelV = 0): int {
    global $createdUids, $seq;
    $seq++;
    $uid = (int)(new Users())->insertGetId([
        'nick_name'      => 'EDT_' . $suffix . '_' . $seq,
        'level'          => $levelV,
        'level_v'        => $levelV,
        'is_distributor' => $isDist,
        'status'         => 1,
        'active'         => 0,
        'create_time'    => time(),
        'update_time'    => time(),
    ]);
    (new UserRelation())->insert([
        'uid'          => $uid,
        'referral_id'  => $referralId,
        'mark_area'    => $markArea,
        'network_time' => 0,
        'mark_change'  => 0,
        'update_time'  => time(),
    ]);
    $createdUids[] = $uid;
    return $uid;
};

$getUser = function (int $uid): array {
    $row = (new Users())->where('id', $uid)->find();
    return $row ? $row->toArray() : [];
};
$getRelation = function (int $uid): array {
    $row = (new UserRelation())->where('uid', $uid)->find();
    return $row ? $row->toArray() : [];
};
$bonusCount = function (array $uids): int {
    if (!$uids) {
        return 0;
    }
    return (int)(new FinanceEarnings())->where('uid', 'in', $uids)
        ->whereOr('from_uid', 'in', $uids)
        ->count();
};

$cleanup = function () use (&$createdUids, $useSqlite, $projectRoot) {
    if ($createdUids) {
        (new UserUpgrade())->where('uid', 'in', $createdUids)->delete();
        (new FinanceEarnings())->where('uid', 'in', $createdUids)
            ->whereOr('from_uid', 'in', $createdUids)->delete();
        (new UserRelation())->where('uid', 'in', $createdUids)->delete();
        (new Users())->where('id', 'in', $createdUids)->delete();
    }
    if ($useSqlite) {
        @unlink($projectRoot . '/tests/.test_runtime.sqlite');
    }
};

register_shutdown_function(function () use ($cleanup) {
    try { $cleanup(); } catch (\Throwable $ignore) {}
});

line(c('用户编辑：分销员/市场/老板升级逻辑测试' . ($useSqlite ? ' [SQLite 本地模式]' : ''), C_BOLD . C_CYAN));

$passed = 0; $total = 0;
$service = new UsersService();

/* ---- 造基础数据 ---- */
$cleanup(); // 先清理残留
$R = $makeUser('referrer', 0, 0, 1, 1);   // 推荐人：已是分销员(level_v=1)
$A = $makeUser('userA', $R, 0, 0, 0);     // 待设分销员
$B = $makeUser('userB', $R, 0, 0, 0);     // 待设分销员
$C = $makeUser('userC', $R, 0, 0, 0);     // 待设分销员
$D = $makeUser('userD', $R, 0, 0, 0);     // 待设老板
$N = $makeUser('userN', $R, 0, 0, 0);     // 普通用户

$bonusBefore = $bonusCount($createdUids);

/* ---- 1. 市场顺序分配 1/2/3 ---- */
section('1. 市场顺序分配：1→2→3');
$service->edit(['id' => $A, 'nick_name' => 'A', 'user_level' => 1, 'act_uid' => '0', 'act_name' => 'test']);
$ra = $getRelation($A);
$total++;
$ok1 = ($ra['mark_area'] ?? 0) === 1;
$passed += assert_case('A 落市场1（推荐人无市场）', $ok1, 'mark_area=' . ($ra['mark_area'] ?? 'null')) ? 1 : 0;

$service->edit(['id' => $B, 'nick_name' => 'B', 'user_level' => 1, 'act_uid' => '0', 'act_name' => 'test']);
$rb = $getRelation($B);
$total++;
$ok2 = ($rb['mark_area'] ?? 0) === 2;
$passed += assert_case('B 落市场2（推荐人已有市场1）', $ok2, 'mark_area=' . ($rb['mark_area'] ?? 'null')) ? 1 : 0;

$service->edit(['id' => $C, 'nick_name' => 'C', 'user_level' => 1, 'act_uid' => '0', 'act_name' => 'test']);
$rc = $getRelation($C);
$total++;
$ok3 = ($rc['mark_area'] ?? 0) === 3;
$passed += assert_case('C 落市场3（推荐人已有市场1、2）', $ok3, 'mark_area=' . ($rc['mark_area'] ?? 'null')) ? 1 : 0;

/* ---- 2. 推荐人升老板 + user_upgrade 记录 ---- */
section('2. 推荐人达成1&2市场 → 自动升老板并写 user_upgrade');
$rUser = $getUser($R);
$total++;
$okBoss = ($rUser['level_v'] ?? -1) === 2 && (int)$rUser['is_distributor'] === 1;
$passed += assert_case('推荐人 R 升级为老板(level_v=2, is_distributor=1)', $okBoss,
    'level_v=' . ($rUser['level_v'] ?? 'null') . ' is_dist=' . ($rUser['is_distributor'] ?? 'null')) ? 1 : 0;

$rUp = (new UserUpgrade())->where('uid', $R)->where('hlevel', 2)
    ->order('id', 'desc')->find();
$total++;
$okUp = !empty($rUp) && ($rUp['about'] ?? '') === '分销员市场布局达成自动升老板'
    && (int)$rUp['type'] === 1 && (int)$rUp['act_type'] === 1;
$passed += assert_case('user_upgrade 写入 R 升老板记录', $okUp,
    $rUp ? ('about=' . $rUp['about']) : '无记录') ? 1 : 0;

/* ---- 3. 已是分销员再设分销员 → 拒绝 ---- */
section('3. 已是分销员再设为分销员 → 拒绝(fail)');
$resp = $service->edit(['id' => $A, 'nick_name' => 'A', 'user_level' => 1, 'act_uid' => '0', 'act_name' => 'test']);
$total++;
$okReject = $resp->isFail();
$passed += assert_case('重复设为分销员被拒绝', $okReject, 'code=' . $resp->getCode() . ' msg=' . $resp->getMsg()) ? 1 : 0;

/* ---- 4. 直接设为老板(level=2) ---- */
section('4. 直接设为老板：is_distributor=1, level_v=2, 同步分配市场');
$respD = $service->edit(['id' => $D, 'nick_name' => 'D', 'user_level' => 2, 'act_uid' => '0', 'act_name' => 'test']);
$total++;
$okDSuccess = $respD->isSuccess();
$passed += assert_case('设为老板返回 success', $okDSuccess, 'code=' . $respD->getCode()) ? 1 : 0;

$dUser = $getUser($D);
$rd = $getRelation($D);
$total++;
$okDBoss = (int)$dUser['is_distributor'] === 1 && (int)$dUser['level_v'] === 2
    && (int)$dUser['level'] === 2 && (int)$rd['mark_area'] > 0;
$passed += assert_case('D 成为老板(is_distributor=1,level_v=2,已分配市场)', $okDBoss,
    'is_dist=' . ($dUser['is_distributor'] ?? 'null') . ' level_v=' . ($dUser['level_v'] ?? 'null')
    . ' mark_area=' . ($rd['mark_area'] ?? 'null')) ? 1 : 0;

/* ---- 5. 设为注册会员对普通用户生效 ---- */
section('5. 设为注册会员(level=0)：普通用户 is_distributor=0');
$respN = $service->edit(['id' => $N, 'nick_name' => 'N', 'user_level' => 0, 'act_uid' => '0', 'act_name' => 'test']);
$nUser = $getUser($N);
$total++;
$okN = $respN->isSuccess() && (int)$nUser['is_distributor'] === 0
    && (int)$nUser['level_v'] === 0 && (int)$nUser['level'] === 0;
$passed += assert_case('N 设为注册会员成功(is_distributor=0)', $okN,
    'is_dist=' . ($nUser['is_distributor'] ?? 'null') . ' level_v=' . ($nUser['level_v'] ?? 'null')) ? 1 : 0;

/* ---- 6. 不触发奖金计算 ---- */
section('6. 全程不触发奖金计算(finance_earnings 无新增)');
$bonusAfter = $bonusCount($createdUids);
$total++;
$okNoBonus = $bonusAfter === $bonusBefore;
$passed += assert_case('finance_earnings 无新增记录', $okNoBonus,
    "before={$bonusBefore} after={$bonusAfter}") ? 1 : 0;

/* ---- 报告 ---- */
section('测试报告');
line('  ' . str_repeat('-', 50));
$summary = sprintf('  合计 %d 项，通过 %d，失败 %d', $total, $passed, $total - $passed);
line($passed === $total ? c($summary . '  ✓ 全部通过', C_GREEN) : c($summary . '  ✗ 存在失败', C_RED));

exit($passed === $total ? 0 : 1);
