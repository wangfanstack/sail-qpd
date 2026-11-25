<?php
/**
 * 课程订单列表「用户信息展示 + 筛选」验收脚本
 *
 * 覆盖：
 *  1. 列表/详情/导出 返回 用户编号(username)、手机号(mobile)、邮箱(email)，且不泄露 users 敏感字段；
 *  2. 筛选：user.username / user.mobile / user.email（模糊）与 uid（精确）均生效；
 *  3. 白名单：未声明字段（如 password）被忽略且不报错；
 *  4. join users 后主键/时间字段无歧义（分页 count 正常）。
 *
 * 安全说明：使用独立测试 uid 与临时课程，测试数据（订单/权益/用户/课程）结束时物理删除。
 * 用法：php tests/course_order_user_search_test.php
 */

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/vendor/autoload.php';

if (class_exists(\Dotenv\Dotenv::class)) {
    if (method_exists(\Dotenv\Dotenv::class, 'createUnsafeImmutable')) {
        \Dotenv\Dotenv::createUnsafeImmutable($projectRoot)->load();
    } else {
        \Dotenv\Dotenv::createMutable($projectRoot)->load();
    }
}
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}
$autoloadFiles = (array) (require $projectRoot . '/config/autoload.php');
foreach (($autoloadFiles['files'] ?? []) as $file) {
    if (file_exists($file)) {
        require_once $file;
    }
}
foreach ([
    \Webman\ThinkOrm\ThinkOrm::class,
    \app\common\bootstrap\SystemConfig::class,
] as $bootstrapClass) {
    if (class_exists($bootstrapClass) && method_exists($bootstrapClass, 'start')) {
        $bootstrapClass::start(null);
    }
}

use app\admin\service\course\CourseAdminService;
use app\common\model\course\Course;
use app\common\model\course\CourseOrder;
use think\facade\Db;

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $extra = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  [PASS] ' . $name . ($extra !== '' ? '（' . $extra . '）' : '') . "\n";
    } else {
        $fail++;
        echo '  [FAIL] ' . $name . ($extra !== '' ? '（' . $extra . '）' : '') . "\n";
    }
}

$uidA = 999000002;
$uidB = 999000003;
$userA = ['username' => 'cbtest_a_' . mt_rand(1000, 9999), 'mobile' => '1380000' . mt_rand(1000, 9999), 'email' => 'cbtest_a_' . mt_rand(1000, 9999) . '@example.com'];
$userB = ['username' => 'cbtest_b_' . mt_rand(1000, 9999), 'mobile' => '1390000' . mt_rand(1000, 9999), 'email' => 'cbtest_b_' . mt_rand(1000, 9999) . '@example.com'];

$tempCourseId = 0;
$cleanup = function () use ($uidA, $uidB, &$tempCourseId): void {
    Db::name('course_order')->whereIn('uid', [$uidA, $uidB])->delete();
    Db::name('user_course_benefit')->whereIn('uid', [$uidA, $uidB])->delete();
    Db::name('users')->whereIn('id', [$uidA, $uidB])->delete();
    if ($tempCourseId > 0) {
        Db::name('course')->where('id', $tempCourseId)->delete();
        $tempCourseId = 0;
    }
};
$cleanup();

$now = msectime();
Db::name('users')->insert([
    'id'          => $uidA,
    'username'    => $userA['username'],
    'mobile'      => $userA['mobile'],
    'email'       => $userA['email'],
    'create_time' => $now,
    'update_time' => $now,
]);
Db::name('users')->insert([
    'id'          => $uidB,
    'username'    => $userB['username'],
    'mobile'      => $userB['mobile'],
    'email'       => $userB['email'],
    'create_time' => $now,
    'update_time' => $now,
]);

$tempCourseId = (int)Db::name('course')->insertGetId([
    'title'       => '[自动化测试] 订单用户信息',
    'type'        => Course::TYPE_PAID,
    'status'      => Course::STATUS_ENABLED,
    'price'       => 66.00,
    'category_id' => 0,
    'duration'    => 0,
    'cover_image' => '',
    'video'       => '',
    'create_time' => $now,
    'update_time' => $now,
]);

$insertOrder = function (int $uid, string $suffix) use ($tempCourseId): string {
    $sn = 'CTEST' . msectime() . $suffix;
    Db::name('course_order')->insert([
        'order_sn'    => $sn,
        'uid'         => $uid,
        'course_id'   => $tempCourseId,
        'course_name' => '[自动化测试] 订单用户信息',
        'price'       => 66.00,
        'pay_amount'  => 66.00,
        'pay_type'    => 2,
        'pay_time'    => msectime(),
        'status'      => CourseOrder::STATUS_PAID,
        'close_time'  => msectime() + 1800000,
        'create_time' => msectime(),
        'update_time' => msectime(),
    ]);
    return $sn;
};
$snA = $insertOrder($uidA, 'A');
$snB = $insertOrder($uidB, 'B');

$service = new CourseAdminService();
$callList = function (array $filter, array $op = []) use ($service) {
    $res = $service->orderList([
        'page'   => 1,
        'limit'  => 20,
        'filter' => json_encode($filter, JSON_UNESCAPED_UNICODE),
        'op'     => json_encode($op, JSON_UNESCAPED_UNICODE),
    ]);
    return $res->getData();
};
$itemsToArray = function ($paginator): array {
    $out = [];
    if ($paginator && method_exists($paginator, 'items')) {
        foreach ($paginator->items() as $item) {
            $out[] = is_object($item) && method_exists($item, 'toArray') ? $item->toArray() : (array)$item;
        }
    }
    return $out;
};

echo "== 课程订单列表用户信息验收 ==\n";
echo "测试用户：{$userA['username']} / {$userA['mobile']} / {$userA['email']}\n";

try {
    // ---------- 1. 展示：用户编号 / 手机号 / 邮箱 ----------
    echo "\n[1] 列表展示用户信息\n";
    $pager = $callList(['uid' => $uidA], ['uid' => '=']);
    check('uid 精确筛选返回 1 条', (int)$pager->total() === 1, '实际 ' . $pager->total());
    $rows = $itemsToArray($pager);
    $row = $rows[0] ?? [];
    check('返回 user.username', ($row['user']['username'] ?? '') === $userA['username'], (string)($row['user']['username'] ?? ''));
    check('返回 user.mobile', ($row['user']['mobile'] ?? '') === $userA['mobile']);
    check('返回 user.email', ($row['user']['email'] ?? '') === $userA['email']);
    check('返回平面字段 username/mobile/email',
        ($row['username'] ?? '') === $userA['username']
        && ($row['mobile'] ?? '') === $userA['mobile']
        && ($row['email'] ?? '') === $userA['email']);
    $json = json_encode($row, JSON_UNESCAPED_UNICODE);
    check('不泄露 users 敏感字段（password/pay_password/salt）',
        stripos($json, 'password') === false && stripos($json, 'salt') === false && stripos($json, 'private') === false);

    // ---------- 2. 筛选：手机号 / 用户编号 / 邮箱 ----------
    echo "\n[2] 用户信息筛选\n";
    $pager = $callList(['user.mobile' => $userA['mobile']]);
    $rowsM = $itemsToArray($pager);
    check('按手机号筛选命中 1 条', (int)$pager->total() === 1 && ($rowsM[0]['order_sn'] ?? '') === $snA, 'total=' . $pager->total());

    $pager = $callList(['user.username' => $userA['username']]);
    $rowsU = $itemsToArray($pager);
    check('按用户编号筛选命中 1 条', (int)$pager->total() === 1 && ($rowsU[0]['order_sn'] ?? '') === $snA, 'total=' . $pager->total());

    $pager = $callList(['user.email' => $userA['email']]);
    $rowsE = $itemsToArray($pager);
    check('按邮箱筛选命中 1 条', (int)$pager->total() === 1 && ($rowsE[0]['order_sn'] ?? '') === $snA, 'total=' . $pager->total());

    // 模糊匹配（默认 %*%）：用编号片段应能命中
    $pager = $callList(['user.mobile' => substr($userA['mobile'], 0, 7)]);
    check('手机号模糊匹配生效', (int)$pager->total() >= 1, 'total=' . $pager->total());

    // 精确匹配（searchOp '='）不应命中不同用户
    $pager = $callList(['user.mobile' => $userB['mobile']]);
    $rowsB = $itemsToArray($pager);
    check('另一用户手机号筛选命中其本人订单',
        (int)$pager->total() === 1 && ($rowsB[0]['order_sn'] ?? '') === $snB, 'total=' . $pager->total());

    // ---------- 3. 白名单防护 ----------
    echo "\n[3] 搜索条件白名单\n";
    $pager = $callList(['password' => 'x', 'not_exist_field' => 'y', 'uid' => $uidB], ['uid' => '=']);
    check('未声明字段被忽略且不影响合法条件', (int)$pager->total() === 1, 'total=' . $pager->total());

    // ---------- 4. 无筛选（分页 count 无歧义） ----------
    echo "\n[4] 基础列表与分页\n";
    $pager = $callList([]);
    check('无筛选列表可正常分页（join 后字段无歧义）', (int)$pager->total() >= 2, 'total=' . $pager->total());
    $pager = $callList(['create_time' => date('Y-m-d 00:00:00') . ' - ' . date('Y-m-d 23:59:59')], ['create_time' => 'range']);
    check('时间范围筛选可用（毫秒区间）', (int)$pager->total() >= 2, 'total=' . $pager->total());

    // ---------- 5. 详情与导出 ----------
    echo "\n[5] 详情与导出\n";
    $orderId = (int)Db::name('course_order')->where('order_sn', $snA)->value('id');
    $detail = $service->orderDetail($orderId)->getData();
    check('详情返回用户信息', ($detail['username'] ?? '') === $userA['username']
        && ($detail['mobile'] ?? '') === $userA['mobile']
        && ($detail['email'] ?? '') === $userA['email']);
    check('详情无敏感字段', stripos(json_encode($detail, JSON_UNESCAPED_UNICODE), 'password') === false);

    $exportRows = $service->orderExportList([
        'filter' => json_encode(['uid' => $uidA], JSON_UNESCAPED_UNICODE),
        'op'     => json_encode(['uid' => '='], JSON_UNESCAPED_UNICODE),
    ]);
    check('导出数据含用户编号/手机号/邮箱', count($exportRows) === 1
        && ($exportRows[0]['username'] ?? '') === $userA['username']
        && ($exportRows[0]['mobile'] ?? '') === $userA['mobile']
        && ($exportRows[0]['email'] ?? '') === $userA['email']);
} finally {
    $cleanup();
}

echo "\nPASS: {$pass}  FAIL: {$fail}\n";
exit($fail > 0 ? 1 : 0);
