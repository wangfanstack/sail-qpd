<?php
/**
 * 「学习课程送积分」验收脚本
 *
 * 覆盖：
 *  1. 活动类型/触发链路/流水类型/菜单权限 注册校验；
 *  2. 空路径边界（非法 uid / 不存在用户 不产生台账）；
 *  3. 命中逻辑（只读模拟：符合条件的用户实际会命中哪一档礼包积分配置）；
 *  4. 幂等与全局唯一（构造临时 type=3 活动 + 伪造成功台账，断言不重复发放，结束后清理）；
 *  5. 台账 / 积分流水 / 冻结记录 三方对账。
 *
 * 安全说明：脚本**不产生任何资金变动**（不做真实入账），构造的测试数据在结束时物理删除。
 * 用法：php tests/activity_learn_point_test.php
 */

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/vendor/autoload.php';

// 与 webman 运行时保持一致地加载 .env：
// 否则 CLI 回落到 config/thinkorm.php 的默认库，校验对象会与运行中的服务不是同一个库。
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

use app\common\model\mall\MallActivity;
use app\common\model\mall\MallActivityGoods;
use app\common\model\mall\MallActivityLearnGrantLog;
use app\common\model\mall\MallGoods;
use app\common\model\mall\MallOrder;
use app\common\model\user\UserDistributor;
use app\common\model\user\UserPointFreeze;
use app\common\service\mall\ActivityTypeService;
use app\common\service\mall\MallActivityPointService;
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

$svc = new MallActivityPointService();
$logModel = new MallActivityLearnGrantLog();

echo "===== 1. 活动类型与链路注册 =====\n";
$types = ActivityTypeService::types();
check('type=3 登记为「学习课程送积分」', ($types[3]['name'] ?? '') === '学习课程送积分');
check('type=3 触发链路为 learn_settle', ($types[3]['trigger'] ?? '') === ActivityTypeService::TRIGGER_LEARN_SETTLE);
/**
 * 学习链路流水 code 以"后台数组参数 activity_type"中的配置为准（后台可调整），
 * 此处只断言"非空且已在 system_water_type 登记"，避免硬编码在配置调整后误报。
 */
$learnWaterCode = (string)($types[3]['water_code'] ?? '');
check('type=3 流水类型 code 已配置', $learnWaterCode !== '', $learnWaterCode);
check('learn_settle 链路类型集合为 [3]', ActivityTypeService::typeIds(ActivityTypeService::TRIGGER_LEARN_SETTLE) === [3]);
check(
    '流水类型 ' . $learnWaterCode . ' 已在 system_water_type 登记',
    $learnWaterCode !== ''
    && (new \app\common\model\system\SystemWaterType())->where('code', $learnWaterCode)->whereNull('del_time')->count() > 0
);
check(
    '常量 TYPE_LEARN_POINT=3 且已登记 TYPE_MAP',
    MallActivity::TYPE_LEARN_POINT === 3 && (MallActivity::TYPE_MAP[3] ?? '') === '学习课程送积分'
);
check(
    '菜单权限已注册（记录页 + 重新发放）',
    (new \app\admin\model\system\SystemMenus())->where('route', 'adminActivityLearnGrantLog')->count() > 0
    && (new \app\admin\model\system\SystemMenus())->where('route', 'adminActivityLearnGrantRetry')->count() > 0
);

echo "===== 2. 空路径边界（不应产生台账/资金） =====\n";
$countBefore = (int)$logModel->whereNull('del_time')->count();
$freezeBefore = (int)(new UserPointFreeze())->whereNull('del_time')->count();
$svc->grantByLearnSettle(0);
$svc->grantByLearnSettle(-5);
$svc->grantByLearnSettle(999999999);
$countAfter = (int)$logModel->whereNull('del_time')->count();
$freezeAfter = (int)(new UserPointFreeze())->whereNull('del_time')->count();
check('非法/不存在 uid 不产生台账', $countBefore === $countAfter, "before={$countBefore} after={$countAfter}");
check('非法/不存在 uid 不产生冻结记录', $freezeBefore === $freezeAfter);

echo "===== 3. 命中逻辑（只读模拟） =====\n";
$sampleUid = (int)(new UserDistributor())->where('status', '>=', 3)->whereNull('del_time')->order('id', 'desc')->value('uid');
$giftIds = [];
if ($sampleUid > 0) {
    $ref = new \ReflectionMethod(MallActivityPointService::class, 'userPurchasedGiftGoods');
    $ref->setAccessible(true);
    $giftIds = (array)$ref->invoke($svc, $sampleUid);
}
echo '  样本用户 uid=' . $sampleUid . '，已购礼包ID：' . (empty($giftIds) ? '（无）' : implode(',', $giftIds)) . "\n";

$now = msectime();
$hits = [];
if (!empty($giftIds)) {
    $hits = (new MallActivityGoods())
        ->alias('ag')
        ->join(['mall_activity' => 'a'], 'a.id = ag.activity_id')
        ->whereIn('ag.goods_id', $giftIds)
        ->whereIn('a.type', ActivityTypeService::typeIds(ActivityTypeService::TRIGGER_LEARN_SETTLE))
        ->where('a.status', MallActivity::STATUS_ON)
        ->where('a.start_time', '<=', $now)
        ->where('a.end_time', '>=', $now)
        ->whereNull('a.del_time')
        ->whereNull('ag.del_time')
        ->field('ag.activity_id, ag.goods_id, ag.goods_name, ag.point, ag.coin_id, a.name as activity_name')
        ->order('a.sort', 'desc')->order('a.id', 'asc')->order('ag.point', 'desc')->order('ag.id', 'asc')
        ->select()->toArray();
}
if (empty($hits)) {
    echo "  当前无命中档（无进行中的 type=3 活动，或样本用户未购对应礼包）——符合预期时可忽略\n";
} else {
    echo '  模拟命中（取最高档）：' . json_encode($hits[0], JSON_UNESCAPED_UNICODE) . "\n";
}

echo "===== 4. 幂等与全局唯一（构造临时数据，结束后清理） =====\n";
$gift = (new MallGoods())->where('is_gift', 1)->whereNull('del_time')->order('id', 'asc')->find();
$buyerUid = 0;
if (!empty($gift)) {
    // 选取"已付清礼包订单、且尚无学习台账"的用户：已有台账会与伪造台账的 uk_uid 冲突导致脚本中断
    $candidateUids = (new MallOrder())
        ->where('is_gift', 1)
        ->where('status', '>=', 1)
        ->where('gift_id', (int)$gift['id'])
        ->where('status_cx', 0)
        ->whereNull('del_time')
        ->order('id', 'desc')
        ->limit(20)
        ->column('uid');
    foreach (array_unique((array)$candidateUids) as $candidateUid) {
        if ((int)Db::name('mall_activity_learn_grant_log')->where('uid', (int)$candidateUid)->count() === 0) {
            $buyerUid = (int)$candidateUid;
            break;
        }
    }
}

if (empty($gift) || $buyerUid <= 0) {
    skipCase('幂等短路与全局唯一验证', '未找到「已付清礼包订单的用户 + 礼包商品」样本');
} else {
    $testActivityId = 0;
    try {
        $now = msectime();
        $testActivityId = (int)Db::name('mall_activity')->insertGetId([
            'type' => MallActivity::TYPE_LEARN_POINT,
            'name' => '[验收脚本]学习送积分' . date('His'),
            'start_time' => $now - 3600 * 1000,
            'end_time' => $now + 3600 * 1000,
            'status' => MallActivity::STATUS_ON,
            'sort' => 0,
            'max_participation' => 0,
            'remark' => '自动化验收临时数据，脚本结束后自动删除',
            'create_time' => $now,
            'update_time' => $now,
        ]);
        Db::name('mall_activity_goods')->insert([
            'activity_id' => $testActivityId,
            'goods_id' => (int)$gift['id'],
            'goods_name' => (string)$gift['name'],
            'coin_id' => 2,
            'point' => 0.01,
            'create_time' => $now,
            'update_time' => $now,
        ]);
        // 伪造"已成功发放"台账：用于验证全局唯一（该用户在本链路已发放过，再次触发应直接跳过）
        Db::name('mall_activity_learn_grant_log')->insert([
            'activity_id' => $testActivityId,
            'activity_name' => '[验收脚本]学习送积分',
            'uid' => $buyerUid,
            'username' => '',
            'goods_id' => (int)$gift['id'],
            'goods_name' => (string)$gift['name'],
            'coin_id' => 2,
            'point' => 0.01,
            'status' => MallActivityLearnGrantLog::STATUS_SUCCESS,
            'err_msg' => '',
            'create_time' => $now,
            'update_time' => $now,
        ]);

        $cntBefore = (int)$logModel->whereNull('del_time')->count();
        $freezeBefore = (int)(new UserPointFreeze())->where('uid', $buyerUid)->whereNull('del_time')->count();
        $waterBefore = (int)Db::name('finance_water_integral')
            ->where('uid', $buyerUid)->where('type_code', $learnWaterCode)->whereNull('del_time')->count();

        $svc->grantByLearnSettle($buyerUid);

        $cntAfter = (int)$logModel->whereNull('del_time')->count();
        $freezeAfter = (int)(new UserPointFreeze())->where('uid', $buyerUid)->whereNull('del_time')->count();
        $waterAfter = (int)Db::name('finance_water_integral')
            ->where('uid', $buyerUid)->where('type_code', $learnWaterCode)->whereNull('del_time')->count();

        check(
            '已有成功台账时不再重复发放（全局每位用户只发一次）',
            $cntBefore === $cntAfter && $freezeAfter === $freezeBefore && $waterAfter === $waterBefore,
            "台账 {$cntBefore}->{$cntAfter}，冻结 {$freezeBefore}->{$freezeAfter}，流水 {$waterBefore}->{$waterAfter}"
        );
    } finally {
        if ($testActivityId > 0) {
            Db::name('mall_activity')->where('id', $testActivityId)->delete();
            Db::name('mall_activity_goods')->where('activity_id', $testActivityId)->delete();
            Db::name('mall_activity_learn_grant_log')->where('activity_id', $testActivityId)->delete();
        }
        echo "  临时测试活动/配置/伪造台账已清理（activity_id={$testActivityId}）\n";
    }
}

echo "===== 5. 台账 / 积分流水 / 冻结记录 三方对账 =====\n";
$rows = (new MallActivityLearnGrantLog())
    ->where('status', MallActivityLearnGrantLog::STATUS_SUCCESS)
    ->whereNull('del_time')
    ->group('uid')
    ->field('uid, SUM(point) as total_point, COUNT(*) as cnt')
    ->select()
    ->toArray();
if (empty($rows)) {
    echo "  暂无学习送积分成功台账，跳过对账（发分后可重跑本脚本核对）\n";
} else {
    $mismatch = 0;
    foreach ($rows as $row) {
        $uid = (int)$row['uid'];
        $logTotal = (float)$row['total_point'];
        $waterTotal = (float)Db::name('finance_water_integral')
            ->where('uid', $uid)->where('type_code', $learnWaterCode)->whereNull('del_time')->sum('amount');
        $freezeTotal = (float)(new UserPointFreeze())
            ->where('uid', $uid)->whereNull('del_time')
            ->where('type', UserPointFreeze::TYPE_MALL_ACTIVITY)
            ->whereIn('from_id', (new MallActivityLearnGrantLog())->where('uid', $uid)->whereNull('del_time')->column('activity_id'))
            ->sum('amount');
        $ok = abs($logTotal - $waterTotal) < 0.0001 && abs($logTotal - $freezeTotal) < 0.0001;
        if (!$ok) {
            $mismatch++;
        }
        echo '  uid=' . $uid . ' 台账=' . $logTotal . ' 流水=' . $waterTotal . ' 冻结=' . $freezeTotal
            . ($ok ? ' [一致]' : ' [不一致]') . "\n";
    }
    check('三方金额一致（学习送积分来源）', $mismatch === 0, "不一致用户数={$mismatch}");
}

echo "\n===== 汇总 =====\n";
echo "PASS={$pass}  FAIL={$fail}  SKIP={$skipped}\n";
exit($fail > 0 ? 1 : 0);
