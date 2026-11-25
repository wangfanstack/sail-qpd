<?php
/**
 * 汇付链路追踪（开户 / 入驻 / 出款 / 查单 逐笔报文流水）
 *
 * 数据源：huifu_trade_log（出款与进件共用，biz_type 区分）
 *   open / busi / busi_modify / apply_query   -> 进件
 *   acct_pay / encashment / refund / query    -> 出款
 *
 * 用法：
 *   php scripts/huifu_trace.php                 # 最近 20 条
 *   php scripts/huifu_trace.php --uid=411       # 指定用户（含其汇付账户状态）
 *   php scripts/huifu_trace.php --limit=50      # 条数
 *   php scripts/huifu_trace.php --follow        # 持续跟踪新增（Ctrl+C 退出）
 *   php scripts/huifu_trace.php --uid=411 --follow
 *
 * 说明：req_body / resp_body 已脱敏（姓名、证件、卡号、手机号、IP），可安全贴给汇付。
 */

require dirname(__DIR__) . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$opt = ['uid' => 0, 'limit' => 20, 'follow' => false];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--uid=(\d+)$/', $a, $m)) {
        $opt['uid'] = (int)$m[1];
    } elseif (preg_match('/^--limit=(\d+)$/', $a, $m)) {
        $opt['limit'] = max(1, (int)$m[1]);
    } elseif ($a === '--follow' || $a === '-f') {
        $opt['follow'] = true;
    }
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $_ENV['DB_HOST'], $_ENV['DB_PORT'], $_ENV['DB_NAME']),
        $_ENV['DB_USER'], $_ENV['DB_PASSWORD'] ?? 'hyking2026',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    fwrite(STDERR, 'CONNECT FAIL: ' . $e->getMessage() . "\n");
    exit(2);
}

const BIZ_LABEL = [
    'open' => '开户',
    'busi' => '入驻',
    'busi_modify' => '换卡',
    'apply_query' => '申请单查询',
    'acct_pay' => '余额支付',
    'encashment' => '取现',
    'refund' => '回冲',
    'query' => '查单',
    'notify' => '通知',
];

function showAccount(PDO $pdo, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    $st = $pdo->prepare('SELECT id,uid,huifu_id,status,apply_no,LEFT(reject_reason,60) reason FROM user_huifu WHERE uid=? AND del_time IS NULL LIMIT 1');
    $st->execute([$uid]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    echo "\n=== user_huifu (uid={$uid}) ===\n";
    if (!$row) {
        echo "  (无记录)\n";
    } else {
        $map = [0 => '未开户', 1 => '开户中', 2 => '待入驻', 3 => '审核中', 4 => '可用', 5 => '失败', 6 => '冻结'];
        printf("  id=%s huifu_id=%s status=%s(%s) apply_no=%s\n",
            $row['id'], $row['huifu_id'] ?: '-', $row['status'],
            $map[(int)$row['status']] ?? '?', $row['apply_no'] ?: '-');
        if (!empty($row['reason'])) {
            echo '  失败原因: ' . $row['reason'] . "\n";
        }
    }
    $st = $pdo->prepare('SELECT id,pay_type,pay_bank,prov_id,area_id,token_no,audit_status,LEFT(pay_card,-0) card FROM user_bank WHERE uid=? AND del_time IS NULL ORDER BY id DESC LIMIT 3');
    $st->execute([$uid]);
    $banks = $st->fetchAll(PDO::FETCH_ASSOC);
    if ($banks) {
        echo "\n=== user_bank ===\n";
        foreach ($banks as $b) {
            printf("  id=%s type=%s bank=%s token_no=%s audit=%s\n",
                $b['id'], $b['pay_type'], $b['pay_bank'] ?: '-', $b['token_no'] ?: '-', $b['audit_status']);
        }
    }
    echo "\n";
}

function showRows(PDO $pdo, int $uid, int $limit, ?int $afterId = null): int
{
    $sql = 'SELECT id,biz_type,uid,req_seq_id,attempt_no,http_code,resp_code,resp_desc,status,cost_ms,create_time
            FROM huifu_trade_log WHERE 1=1';
    $args = [];
    if ($uid > 0) {
        $sql .= ' AND uid=?';
        $args[] = $uid;
    }
    if ($afterId !== null) {
        $sql .= ' AND id>?';
        $args[] = $afterId;
    }
    $sql .= ' ORDER BY id ' . ($afterId !== null ? 'ASC' : 'DESC') . ' LIMIT ' . (int)$limit;

    $st = $pdo->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if ($afterId === null) {
        $rows = array_reverse($rows);
    }

    $maxId = (int)($afterId ?? 0);
    foreach ($rows as $r) {
        $maxId = max($maxId, (int)$r['id']);
        $st3 = [1 => 'OK', 0 => 'FAIL', 2 => 'UNKNOWN'][(int)$r['status']] ?? '?';
        printf("%s  %-13s %-3s http=%-4s %-10s %-36s %s  %sms\n",
            date('m-d H:i:s', (int)($r['create_time'] / 1000)),
            BIZ_LABEL[$r['biz_type']] ?? $r['biz_type'],
            $r['uid'] ?: '-',
            $r['http_code'] ?: '-',
            $r['resp_code'] ?: '-',
            mb_substr((string)$r['resp_desc'], 0, 36),
            $st3,
            $r['cost_ms']
        );
    }
    if (!$rows) {
        echo "  (无流水)\n";
    }
    return $maxId;
}

echo "=== huifu_trade_log" . ($opt['uid'] > 0 ? " (uid={$opt['uid']})" : '') . " ===\n";
$lastId = showRows($pdo, $opt['uid'], $opt['limit']);
showAccount($pdo, $opt['uid']);

if ($opt['follow']) {
    echo "--- following (new rows only, Ctrl+C to stop) ---\n";
    while (true) {
        sleep(2);
        $newLast = showRows($pdo, $opt['uid'], 50, $lastId);
        if ($newLast !== $lastId) {
            $lastId = $newLast;
        }
    }
}
