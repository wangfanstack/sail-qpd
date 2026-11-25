<?php
/**
 * 用户编辑页：手机号唯一性校验 + 冗余字段清理回归测试
 * ---------------------------------------------------------------------------
 * 目标：验证 UsersService::edit 在后台编辑用户时：
 *   1. 修改为【已存在】的手机号 → 拒绝(fail)，提示“该手机号已存在”。
 *   2. 修改为【全局唯一】的手机号 → 成功，且 users.mobile 已更新。
 *   3. 修改为【与自身相同】的手机号（未变化）→ 成功，不触发唯一冲突。
 *   4. 不传入 mobile（历史调用方式）→ 不影响原有等级/昵称逻辑，正常成功。
 *
 * 迁移回归：user_upgrade / user_address / finance_withdraw 的冗余
 *   mobile/email 副本已删除，本测试使用的 SQLite 结构不再包含这些列，
 *   验证 edit() 写入 user_upgrade 时不再依赖这些列。
 *
 * 说明：默认使用项目数据库（config/thinkorm.php）；设置 TEST_SQLITE=1
 *       则改用本地 SQLite 文件库（需 pdo_sqlite 扩展）验证逻辑，避免依赖
 *       远程 MySQL。测试数据以打标 uid 跟踪，结束自动清理。
 *
 * 退出码：0 全部通过；1 存在失败；2 环境/前置不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

use app\admin\model\user\UserRelation;
use app\admin\model\Users;
use app\admin\service\UsersService;
use think\facade\Db;

$projectRoot = dirname(__DIR__);

/* ---- 加载运行时 ---- */
require_once $projectRoot . '/vendor/autoload.php';
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}
// 独立运行脚本时，框架不会自动加载 app/functions.php，手动补齐助手函数（如 res()）
if (!function_exists('res')) {
    require_once $projectRoot . '/app/functions.php';
}

$useSqlite = (bool)(getenv('TEST_SQLITE') ?: false) && extension_loaded('pdo_sqlite');
if ($useSqlite) {
    $sqliteFile = $projectRoot . '/tests/.test_mobile_runtime.sqlite';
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
    // 新结构：user_upgrade 不再含 mobile/email 冗余列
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
            type INTEGER DEFAULT 0, level INTEGER DEFAULT 0,
            hlevel INTEGER DEFAULT 0, act_type INTEGER DEFAULT 0, act_uid TEXT,
            about TEXT, create_time INTEGER, update_time INTEGER, del_time INTEGER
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
$runToken = substr(md5(uniqid('', true)), 0, 8); // 每次运行唯一，避免重跑时 username 冲突

// 预清理：删除历史上意外残留的测试数据（按前缀）
try {
    (new Users())->where('username', 'like', 'MOB_' . $runToken . '\\_%')->delete();
} catch (\Throwable $ignore) {}

$makeUser = function (string $suffix, string $mobile): int {
    global $createdUids, $seq, $runToken;
    $seq++;
    $uid = (int)(new Users())->insertGetId([
        'username'   => 'MOB_' . $runToken . '_' . $suffix . '_' . $seq,
        'nick_name'  => 'MOB_' . $suffix,
        'mobile'     => $mobile,
        'email'      => $suffix . '@example.com',
        'level'      => 0,
        'level_v'    => 0,
        'is_distributor' => 0,
        'status'     => 1,
        'active'     => 0,
        'create_time' => time(),
        'update_time' => time(),
    ]);
    (new UserRelation())->insert([
        'uid'          => $uid,
        'referral_id'  => 0,
        'mark_area'    => 0,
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

$cleanup = function () use (&$createdUids, $useSqlite, $projectRoot) {
    if ($createdUids) {
        (new UserRelation())->where('uid', 'in', $createdUids)->delete();
        (new Users())->where('id', 'in', $createdUids)->delete();
    }
    if ($useSqlite) {
        @unlink($projectRoot . '/tests/.test_mobile_runtime.sqlite');
    }
};

register_shutdown_function(function () use ($cleanup) {
    try { $cleanup(); } catch (\Throwable $ignore) {}
});

line(c('用户编辑：手机号唯一性校验测试' . ($useSqlite ? ' [SQLite 本地模式]' : ''), C_BOLD . C_CYAN));

$passed = 0; $total = 0;
$service = new UsersService();

/* ---- 造基础数据 ---- */
$cleanup();
$A = $makeUser('userA', '13800000001');
$B = $makeUser('userB', '13800000002');

/* ---- 1. 修改为已存在手机号 → 拒绝 ---- */
section('1. 修改为已存在手机号 → 拒绝');
$resp = $service->edit([
    'id' => $A, 'nick_name' => 'A', 'user_level' => 0,
    'mobile' => '13800000002', 'act_uid' => '0', 'act_name' => 'test',
]);
$total++;
$ok1 = $resp->isFail() && strpos($resp->getMsg(), '手机号已存在') !== false;
$passed += assert_case('重复手机号被拒绝并提示', $ok1,
    'code=' . $resp->getCode() . ' msg=' . $resp->getMsg()) ? 1 : 0;

$aAfter = $getUser($A);
$total++;
$ok1b = ($aAfter['mobile'] ?? '') === '13800000001'; // 数据库未被污染
$passed += assert_case('拒绝后原手机号保持不变', $ok1b, 'mobile=' . ($aAfter['mobile'] ?? 'null')) ? 1 : 0;

/* ---- 2. 修改为全局唯一手机号 → 成功并更新 ---- */
section('2. 修改为唯一手机号 → 成功并更新主表');
$resp2 = $service->edit([
    'id' => $A, 'nick_name' => 'A', 'user_level' => 0,
    'mobile' => '13800000003', 'act_uid' => '0', 'act_name' => 'test',
]);
$total++;
$ok2 = $resp2->isSuccess();
$passed += assert_case('唯一手机号保存成功', $ok2, 'code=' . $resp2->getCode()) ? 1 : 0;

$aAfter2 = $getUser($A);
$total++;
$ok2b = ($aAfter2['mobile'] ?? '') === '13800000003';
$passed += assert_case('users.mobile 已更新为新值', $ok2b, 'mobile=' . ($aAfter2['mobile'] ?? 'null')) ? 1 : 0;

/* ---- 3. 修改为与自身相同手机号 → 成功（不冲突） ---- */
section('3. 手机号未变化 → 成功（不触发唯一冲突）');
$resp3 = $service->edit([
    'id' => $A, 'nick_name' => 'A2', 'user_level' => 0,
    'mobile' => '13800000003', 'act_uid' => '0', 'act_name' => 'test',
]);
$total++;
$ok3 = $resp3->isSuccess();
$passed += assert_case('与自身相同手机号允许保存', $ok3, 'code=' . $resp3->getCode()) ? 1 : 0;

/* ---- 4. 不传 mobile（历史调用方式）→ 正常 ---- */
section('4. 不传 mobile → 不影响原逻辑');
$resp4 = $service->edit([
    'id' => $B, 'nick_name' => 'B2', 'user_level' => 0,
    'act_uid' => '0', 'act_name' => 'test',
]);
$total++;
$ok4 = $resp4->isSuccess();
$passed += assert_case('未传 mobile 时正常成功', $ok4, 'code=' . $resp4->getCode()) ? 1 : 0;

$bAfter = $getUser($B);
$total++;
$ok4b = ($bAfter['mobile'] ?? '') === '13800000002'; // 原手机号不受影响
$passed += assert_case('未传 mobile 时原手机号保持不变', $ok4b, 'mobile=' . ($bAfter['mobile'] ?? 'null')) ? 1 : 0;

/* ---- 报告 ---- */
section('测试报告');
line('  ' . str_repeat('-', 50));
$summary = sprintf('  合计 %d 项，通过 %d，失败 %d', $total, $passed, $total - $passed);
line($passed === $total ? c($summary . '  ✓ 全部通过', C_GREEN) : c($summary . '  ✗ 存在失败', C_RED));

exit($passed === $total ? 0 : 1);
