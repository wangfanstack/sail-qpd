<?php
/**
 * PointDeductService 临时执行脚本（CLI）
 * ---------------------------------------------------------------------------
 * 复用 webman 运行时引导，调用 app\common\service\PointDeductService 的各方法。
 *
 * 用法（在项目根目录执行）：
 *   php tests/point_deduct_run.php <action> [参数]
 *
 * action 说明：
 *   available           查询某用户可用积分
 *                       PHP_USER_UID=123 php tests/point_deduct_run.php available
 *   deduct-credit       佣金入账扣积分（旁路，不阻断）
 *                       PHP_USER_UID=123 PHP_AMOUNT=100 php tests/point_deduct_run.php deduct-credit
 *   deduct-exchange     积分兑换扣减（足额才扣，不足拒绝）
 *                       PHP_USER_UID=123 PHP_AMOUNT=50 php tests/point_deduct_run.php deduct-exchange
 *   sync-freeze         将旧积分流水同步生成冻结记录（一次性迁移，幂等）
 *                       [PHP_USER_UID=可选] [PHP_PAGE=500] php tests/point_deduct_run.php sync-freeze
 *   freeze-info         查看某用户当前未到期冻结明细
 *                       PHP_USER_UID=123 php tests/point_deduct_run.php freeze-info
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/vendor/autoload.php';
if (class_exists(\support\App::class) && method_exists(\support\App::class, 'loadAllConfig')) {
    \support\App::loadAllConfig(['route']);
}
// 与框架 bootstrap 一致：加载 autoload.files 中定义的全局函数（sysConfig / msectime 等）
$autoloadFiles = (array) (require $projectRoot . '/config/autoload.php');
foreach (($autoloadFiles['files'] ?? []) as $file) {
    if (file_exists($file)) {
        require_once $file;
    }
}

use app\common\service\PointDeductService;
use app\common\model\user\UserPointFreeze;

$action = $argv[1] ?? '';
$uid = (int)(getenv('PHP_USER_UID') ?: 0);
$amount = (float)(getenv('PHP_AMOUNT') ?: 0);
$page = (int)(getenv('PHP_PAGE') ?: 500);

if ($action === '') {
    fwrite(STDERR, "用法: php tests/point_deduct_run.php <available|deduct-credit|deduct-exchange|sync-freeze|freeze-info> [env: PHP_USER_UID / PHP_AMOUNT / PHP_PAGE]\n");
    exit(2);
}

$svc = new PointDeductService();

switch ($action) {
    case 'available':
        if (!$uid) { fwrite(STDERR, "需设置 PHP_USER_UID\n"); exit(2); }
        $avail = $svc->getAvailable($uid);
        echo "uid={$uid} 可用积分(扣除未到期冻结)={$avail}\n";
        break;

    case 'deduct-credit':
        if (!$uid || $amount <= 0) { fwrite(STDERR, "需设置 PHP_USER_UID 和 PHP_AMOUNT>0\n"); exit(2); }
        $svc->deductOnBonusCredit($uid, $amount);
        echo "deductOnBonusCredit(uid={$uid}, amount={$amount}) 已执行（详见日志）\n";
        break;

    case 'deduct-exchange':
        if (!$uid || $amount <= 0) { fwrite(STDERR, "需设置 PHP_USER_UID 和 PHP_AMOUNT>0\n"); exit(2); }
        $ok = $svc->deductForExchange($uid, $amount);
        echo ($ok ? "兑换扣减成功" : "兑换扣减失败(可用积分不足或异常)") . " uid={$uid} amount={$amount}\n";
        break;

    case 'sync-freeze':
        $targetUid = $uid > 0 ? $uid : null;
        $n = $svc->syncFreezeFromWaters($targetUid, $page);
        $scope = $targetUid ? "uid={$targetUid}" : "全量";
        echo "syncFreezeFromWaters({$scope}, pageSize={$page}) 新增冻结记录 {$n} 条\n";
        break;

    case 'freeze-info':
        if (!$uid) { fwrite(STDERR, "需设置 PHP_USER_UID\n"); exit(2); }
        $coinId = $svc->getDeductCoinId();
        $now = msectime();
        $rows = (new UserPointFreeze())
            ->where(['uid' => $uid, 'coin_id' => $coinId])
            ->where('freeze_until', '>', $now)
            ->select();
        echo "uid={$uid} coin_id={$coinId} 未到期冻结明细共 " . $rows->count() . " 条:\n";
        foreach ($rows as $r) {
            echo "  id={$r['id']} amount={$r['amount']} freeze_until={$r['freeze_until']} type={$r['type']} from_id={$r['from_id']}\n";
        }
        break;

    default:
        fwrite(STDERR, "未知 action: {$action}\n");
        exit(2);
}
