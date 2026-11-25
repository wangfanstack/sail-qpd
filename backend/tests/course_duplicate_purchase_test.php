<?php
/**
 * 课程重复购买防护回归测试
 *
 * 覆盖：
 *  1. 下单收敛：同课程待支付订单复用（同一 order_sn、reused=1、close_time 顺延，仅 1 张待支付单）；
 *  2. 已购拦截：下单 / 课程支付发起 / 统一支付入口（CourseBusiness::before）三处均被拦截；
 *  3. 越权拦截：他人订单禁止发起支付（40206）；
 *  4. 支付成功闸门：先占权益后标订单；重复购买（内部支付）返回失败、订单保持待支付、权益不被覆盖；
 *  5. 幂等：同订单重复回调不重复写权益；
 *  6. 过期单拦截（40208）；
 *  7. 外部支付竞态兜底：标记订单已支付 + 权益归原单（转人工退款）；
 *  8. 已支付但权益缺失的历史脏数据：禁止再次下单。
 *
 * 安全说明：使用独立测试 uid（999000001），不触碰真实用户数据；
 *          不产生资金变动（不调用真实支付链路，仅调用业务 success 回调）；测试记录结束时物理删除。
 * 用法：php tests/course_duplicate_purchase_test.php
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

use app\api\service\course\CourseOrderService;
use app\common\constants\course\CourseErrorCode;
use app\common\model\course\Course;
use app\common\model\course\CourseOrder;
use app\common\model\course\UserCourseBenefit;
use app\common\pay\business\CourseBusiness;
use app\common\service\coin\CoinService;
use think\facade\Db;

$pass = 0;
$fail = 0;
$skipped = 0;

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

function skipCase(string $name, string $why = ''): void
{
    global $skipped;
    $skipped++;
    echo '  [SKIP] ' . $name . ($why !== '' ? '（' . $why . '）' : '') . "\n";
}

$uid = 999000001; // 独立测试用户，避免污染真实数据
$tempCourseId = 0; // 库中无付费课程时创建的临时课程，测试结束后删除

$cleanup = function () use ($uid, &$tempCourseId): void {
    Db::name('course_order')->where('uid', $uid)->delete();
    Db::name('user_course_benefit')->where('uid', $uid)->delete();
    Db::name('users')->where('id', $uid)->delete();
    if ($tempCourseId > 0) {
        Db::name('course')->where('id', $tempCourseId)->delete();
        $tempCourseId = 0;
    }
};

$cleanup();

// 下单链路的 lockUser 为 fail-closed（用户行不存在即拒绝），故测试须先创建真实测试用户
$now = msectime();
Db::name('users')->insert([
    'id'          => $uid,
    'username'    => 'cbtest_dup_' . mt_rand(1000, 9999),
    'mobile'      => '1360000' . mt_rand(1000, 9999),
    'email'       => 'cbtest_dup_' . mt_rand(1000, 9999) . '@example.com',
    'create_time' => $now,
    'update_time' => $now,
]);

$course = Db::name('course')->where('type', Course::TYPE_PAID)
    ->where('status', Course::STATUS_ENABLED)
    ->whereNull('del_time')
    ->where('price', '>', 0)
    ->field('id,title,price')
    ->find();

echo "== 课程重复购买防护回归测试 ==\n";

if (empty($course)) {
    $now = msectime();
    $tempCourseId = (int)Db::name('course')->insertGetId([
        'title'       => '[自动化测试] 课程重复购买防护',
        'type'        => Course::TYPE_PAID,
        'status'      => Course::STATUS_ENABLED,
        'price'       => 99.00,
        'category_id' => 0,
        'duration'    => 0,
        'cover_image' => '',
        'video'       => '',
        'create_time' => $now,
        'update_time' => $now,
    ]);
    $course = Db::name('course')->where('id', $tempCourseId)->field('id,title,price')->find();
    echo "库中无付费课程，已创建临时测试课程 #{$tempCourseId}（测试结束后自动删除）\n";
}
if (empty($course)) {
    skipCase('全部用例', '临时课程创建失败');
    echo "\nPASS: {$pass}  FAIL: {$fail}  SKIP: {$skipped}\n";
    exit(0);
}

echo '测试课程：#' . $course['id'] . ' ' . $course['title'] . "\n";

$courseId = (int)$course['id'];
$price = (float)$course['price'];
$orderService = new CourseOrderService();
$business = new CourseBusiness();

$orderRow = function (string $orderSn) use ($uid, $courseId, $course) {
    return Db::name('course_order')->where('order_sn', $orderSn)->where('uid', $uid)->find();
};
$insertOrder = function (string $orderSn) use ($uid, $courseId, $course): void {
    $now = msectime();
    Db::name('course_order')->insert([
        'order_sn'    => $orderSn,
        'uid'         => $uid,
        'course_id'   => $courseId,
        'course_name' => $course['title'],
        'price'       => (float)$course['price'],
        'pay_amount'  => (float)$course['price'],
        'pay_type'    => 0,
        'pay_time'    => 0,
        'status'      => CourseOrder::STATUS_PENDING,
        'close_time'  => $now + 1800000,
        'create_time' => $now,
        'update_time' => $now,
    ]);
};
$insertBenefit = function (string $sourceSn) use ($uid, $courseId): void {
    $now = msectime();
    Db::name('user_course_benefit')->insert([
        'uid'         => $uid,
        'course_id'   => $courseId,
        'source'      => UserCourseBenefit::SOURCE_BUY,
        'source_sn'   => $sourceSn,
        'package_id'  => 0,
        'status'      => UserCourseBenefit::STATUS_VALID,
        'expire_time' => 0,
        'create_time' => $now,
        'update_time' => $now,
    ]);
};
$benefitSn = function () use ($uid, $courseId) {
    return (string)Db::name('user_course_benefit')->where('uid', $uid)->where('course_id', $courseId)->value('source_sn');
};

// 内部支付币种：取一个不在 outside_coin 中的 coin_id（模拟余额支付）
$outCoins = [];
try {
    $outCoins = (array)arrConfig()->getParam('outside_coin');
} catch (\Throwable $e) {
    // 配置缺失：内部支付走默认币种 999，外部支付兜底仍按"保守外部"验证
}
$innerCoinId = array_key_exists(999, $outCoins) ? 999999 : 999;
$payInner = [[$innerCoinId, $price, $price]];

try {
    // ---------- 1. 下单收敛与复用 ----------
    echo "\n[1] 下单收敛与复用\n";
    $r1 = $orderService->create($uid, $courseId);
    $d1 = $r1->getData();
    check('首次下单成功且返回订单号', !$r1->isFail() && !empty($d1['order_sn']));
    check('首次下单 reused=0', !$r1->isFail() && (int)($d1['reused'] ?? -1) === 0);
    $sn1 = (string)($d1['order_sn'] ?? '');

    $r2 = $orderService->create($uid, $courseId);
    $d2 = $r2->getData();
    check('重复下单复用同一订单号', !$r2->isFail() && (string)($d2['order_sn'] ?? '') === $sn1 && $sn1 !== '');
    check('复用标记 reused=1', (int)($d2['reused'] ?? 0) === 1);
    check('复用顺延 close_time', (int)($d2['expire_at'] ?? 0) > (int)($d1['expire_at'] ?? 0));
    $pendingCnt = (int)Db::name('course_order')->where('uid', $uid)->where('course_id', $courseId)
        ->where('status', CourseOrder::STATUS_PENDING)->whereNull('del_time')->count();
    check('同课程仅存在 1 张待支付订单', $pendingCnt === 1, '实际 ' . $pendingCnt);

    // ---------- 2. 已购拦截 ----------
    echo "\n[2] 已购拦截（下单/支付发起/统一支付入口）\n";
    $insertBenefit($sn1);
    $r3 = $orderService->create($uid, $courseId);
    check('已购后再下单被拦截 40201', $r3->isFail() && $r3->getCode() === CourseErrorCode::DUPLICATE_PURCHASE);
    $r4 = $orderService->pay($uid, $sn1);
    check('已购后课程支付发起被拦截 40201', $r4->isFail() && $r4->getCode() === CourseErrorCode::DUPLICATE_PURCHASE);
    $r5 = $business->before($uid, $payInner, $sn1, []);
    check('已购后统一支付入口被拦截 40201', $r5->isFail() && $r5->getCode() === CourseErrorCode::DUPLICATE_PURCHASE);

    // ---------- 3. 越权拦截 ----------
    echo "\n[3] 越权拦截\n";
    $r6 = $business->before($uid + 1, $payInner, $sn1, []);
    check('他人订单禁止发起支付 40206', $r6->isFail() && $r6->getCode() === CourseErrorCode::ORDER_FORBID_PAY);
    $r6b = $orderService->pay($uid + 1, $sn1);
    check('他人订单禁止课程支付发起 40206', $r6b->isFail() && $r6b->getCode() === CourseErrorCode::ORDER_FORBID_PAY);

    // ---------- 4. 支付成功闸门（核心：先占权益、后标订单） ----------
    echo "\n[4] 支付成功闸门（重复购买拦截）\n";
    Db::name('user_course_benefit')->where('uid', $uid)->delete(); // 恢复"未购"态
    Db::name('course_order')->where('uid', $uid)->delete();
    $snA = 'CTEST' . msectime() . 'A';
    $snB = 'CTEST' . msectime() . 'B';
    $insertOrder($snA);
    $insertOrder($snB);

    $resA = $business->success($uid, $payInner, $snA, $price, []);
    check('首单支付成功（订单置为已支付）',
        !$resA->isFail() && (int)($orderRow($snA)['status'] ?? -1) === CourseOrder::STATUS_PAID);
    check('首单支付成功（权益落库并归属本单）', $benefitSn() === $snA);

    // 漏洞原始场景：用户回头支付另一张旧待支付单
    $resB = $business->success($uid, $payInner, $snB, $price, []);
    check('重复购买被闸门拦截（内部支付返回失败）', $resB->isFail() && $resB->getCode() === CourseErrorCode::DUPLICATE_PURCHASE);
    check('重复购买订单保持待支付（未标记已支付）',
        (int)($orderRow($snB)['status'] ?? -1) === CourseOrder::STATUS_PENDING);
    check('权益未被二次覆盖', $benefitSn() === $snA);

    // ---------- 5. 幂等（重复回调） ----------
    echo "\n[5] 幂等（重复回调）\n";
    $resA2 = $business->success($uid, $payInner, $snA, $price, []);
    check('同订单重复回调幂等成功', !$resA2->isFail());
    $benefitCnt = (int)Db::name('user_course_benefit')->where('uid', $uid)->where('course_id', $courseId)->count();
    check('权益记录唯一（仅 1 条）', $benefitCnt === 1, '实际 ' . $benefitCnt);

    // ---------- 6. 过期单拦截 ----------
    echo "\n[6] 过期订单拦截\n";
    Db::name('course_order')->where('order_sn', $snB)->update(['close_time' => msectime() - 1000]);
    Db::name('user_course_benefit')->where('uid', $uid)->delete(); // 排除已购因素，单独验证过期拦截
    $r7 = $orderService->pay($uid, $snB);
    check('过期订单支付发起被拦截 40208', $r7->isFail() && $r7->getCode() === CourseErrorCode::ORDER_EXPIRED);

    // ---------- 7. 外部支付竞态兜底 ----------
    echo "\n[7] 外部支付竞态兜底（标 paid + 转人工退款）\n";
    Db::name('user_course_benefit')->where('uid', $uid)->delete();
    Db::name('course_order')->where('uid', $uid)->delete();
    $snC = 'CTEST' . msectime() . 'C';
    $snD = 'CTEST' . msectime() . 'D';
    $insertOrder($snC);
    $insertOrder($snD);
    $insertBenefit($snD); // 模拟另一路（外部渠道）已完成支付并开通权益
    $outCoinId = !empty($outCoins) ? (int)array_key_first($outCoins) : 100;
    $resC = $business->success($uid, [[$outCoinId, $price, $price]], $snC, $price, []);
    check('外部支付竞态：订单标记已支付（便于人工退款）',
        !$resC->isFail() && (int)($orderRow($snC)['status'] ?? -1) === CourseOrder::STATUS_PAID);
    check('外部支付竞态：权益仍归属原订单', $benefitSn() === $snD);

    // ---------- 8. 已支付但权益缺失（历史脏数据） ----------
    echo "\n[8] 已支付但权益缺失的历史脏数据\n";
    Db::name('user_course_benefit')->where('uid', $uid)->delete();
    Db::name('course_order')->where('uid', $uid)->delete();
    $snE = 'CTEST' . msectime() . 'E';
    $insertOrder($snE);
    Db::name('course_order')->where('order_sn', $snE)->update(['status' => CourseOrder::STATUS_PAID]);
    $r8 = $orderService->create($uid, $courseId);
    check('存在已支付订单但权益缺失时禁止再次下单 40201',
        $r8->isFail() && $r8->getCode() === CourseErrorCode::DUPLICATE_PURCHASE);

    // ---------- 9. 结构自检：权益唯一键（并发兜底） ----------
    echo "\n[9] 结构自检（并发兜底依赖）\n";
    $uniqRows = Db::query(
        'SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? GROUP BY INDEX_NAME',
        ['user_course_benefit', 'uniq_uid_course']
    );
    $uniqCols = (string)($uniqRows[0]['cols'] ?? '');
    check('user_course_benefit 唯一键 uniq_uid_course(uid,course_id) 存在', strtolower($uniqCols) === 'uid,course_id', '实际 ' . ($uniqCols ?: '缺失'));

    // ---------- 10. 支付方式文案（历史 bug：积分支付显示为"支付宝"） ----------
    echo "\n[10] 支付方式文案\n";
    Db::name('user_course_benefit')->where('uid', $uid)->delete();
    Db::name('course_order')->where('uid', $uid)->delete();
    $snF = 'CTEST' . msectime() . 'F';
    $insertOrder($snF);
    Db::name('course_order')->where('order_sn', $snF)->update([
        'status'   => CourseOrder::STATUS_PAID,
        'pay_type' => 2, // 2=积分（system_coin）
        'pay_time' => msectime(),
    ]);
    $detail = $orderService->detail($uid, $snF);
    $paymentText = (string)($detail->getData()['payment'] ?? '');
    $expectName = '积分';
    try {
        $expectName = (string)((new CoinService())->getNames()[2] ?? '积分');
    } catch (\Throwable $e) {
        // 配置缺失时按默认文案断言
    }
    check('积分支付订单展示为「' . $expectName . '」而非支付宝', $paymentText === $expectName && $paymentText !== '支付宝', '实际 ' . $paymentText);

    // ---------- 11. 已支付但权益缺失：回调重试补开通（不覆盖原 pay_time） ----------
    echo "\n[11] 已支付但权益缺失的回调补开通\n";
    Db::name('user_course_benefit')->where('uid', $uid)->delete();
    Db::name('course_order')->where('uid', $uid)->delete();
    $snG = 'CTEST' . msectime() . 'G';
    $insertOrder($snG);
    $originalPayTime = msectime() - 60000; // 1 分钟前的支付时间
    Db::name('course_order')->where('order_sn', $snG)->update([
        'status'   => CourseOrder::STATUS_PAID,
        'pay_type' => 2,
        'pay_time' => $originalPayTime,
    ]);
    $resG = $business->success($uid, $payInner, $snG, $price, []);
    check('已支付但权益缺失：回调补开通成功', !$resG->isFail() && $benefitSn() === $snG);
    check('补开通不覆盖原支付时间',
        (int)Db::name('course_order')->where('order_sn', $snG)->value('pay_time') === $originalPayTime);

    $resG2 = $business->success($uid, $payInner, $snG, $price, []);
    check('补开通后重复回调幂等（权益仅 1 条）', !$resG2->isFail()
        && (int)Db::name('user_course_benefit')->where('uid', $uid)->where('course_id', $courseId)->count() === 1);

    // ---------- 12. 支付金额校验（不足额拒绝开通，事务回滚无残留） ----------
    echo "\n[12] 支付金额校验\n";
    Db::name('user_course_benefit')->where('uid', $uid)->delete();
    Db::name('course_order')->where('uid', $uid)->delete();
    $snH = 'CTEST' . msectime() . 'H';
    $insertOrder($snH);
    $blocked = false;
    try {
        // 模拟真实链路：success 由支付事务包裹，异常即整体回滚
        Db::transaction(function () use ($business, $uid, $payInner, $snH, $price) {
            $business->success($uid, $payInner, $snH, round($price / 2, 2), []);
        });
    } catch (\Throwable $e) {
        $blocked = true;
    }
    check('支付金额不足时拒绝开通权益', $blocked
        && (int)Db::name('course_order')->where('order_sn', $snH)->value('status') === CourseOrder::STATUS_PENDING
        && (int)Db::name('user_course_benefit')->where('uid', $uid)->where('course_id', $courseId)->count() === 0);
} finally {
    $cleanup();
}

echo "\nPASS: {$pass}  FAIL: {$fail}  SKIP: {$skipped}\n";
exit($fail > 0 ? 1 : 0);
