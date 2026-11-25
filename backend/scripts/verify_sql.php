<?php
/**
 * SQL self-check for sql/add_withdraw_huifu.sql
 *
 * Why: the incremental script has twice drifted from the live schema
 *   (1) COMMENT placed after AFTER  -> 1064, never executed because the table
 *       had been built by ad-hoc statements
 *   (2) unique key uk_req vs uk_req_attempt -> log insert silently failed
 * Running the file against a throw-away copy of the schema catches both.
 *
 * How:
 *   1. parse the incremental file into statements
 *   2. create "tmpv_" shadow tables copied from the live schema (CREATE TABLE LIKE)
 *   3. drop the columns the script is about to add  => schema BEFORE migration
 *   4. replay every statement with table names rewritten to tmpv_*
 *   5. assert columns / nullability / indexes / comments / config rows
 *   6. drop shadow tables
 *
 * Usage:  php scripts/verify_sql.php [-v] [--keep]
 *   -v      print every statement result
 *   --keep  keep tmpv_* tables for manual inspection
 *
 * Exit: 0 all good, 1 assertion failed, 2 fatal (parse/connection)
 */

require dirname(__DIR__) . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$root = dirname(__DIR__);
$file = $root . '/sql/add_withdraw_huifu.sql';
$verbose = in_array('-v', $argv, true) || in_array('--verbose', $argv, true);
$keep = in_array('--keep', $argv, true);

/** real table => shadow table */
$tables = [
    'user_huifu'              => 'tmpv_user_huifu',
    'huifu_trade_log'         => 'tmpv_huifu_trade_log',
    'huifu_reconcile_diff'    => 'tmpv_huifu_reconcile_diff',
    'user_bank'               => 'tmpv_user_bank',
    'finance_withdraw'        => 'tmpv_finance_withdraw',
    'system_parameter'        => 'tmpv_system_parameter',
    'system_parameter_group'  => 'tmpv_system_parameter_group',
    'system_settlement'       => 'tmpv_system_settlement',
    'system_menus'            => 'tmpv_system_menus',
];

/** tables that already exist and must be copied before replay */
$preexisting = ['user_bank', 'finance_withdraw', 'system_parameter', 'system_parameter_group', 'system_settlement', 'system_menus'];

// ---------------------------------------------------------------
// 0. connection
// ---------------------------------------------------------------
try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $_ENV['DB_HOST'], $_ENV['DB_PORT'], $_ENV['DB_NAME']),
        $_ENV['DB_USER'], $_ENV['DB_PASSWORD'] ?? 'hyking2026',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "CONNECT FAIL: {$e->getMessage()}\n");
    exit(2);
}

// ---------------------------------------------------------------
// 1. parse statements + columns to be added
// ---------------------------------------------------------------
if (!is_file($file)) {
    fwrite(STDERR, "SQL file not found: {$file}\n");
    exit(2);
}
$raw = file_get_contents($file);
$lines = explode("\n", str_replace("\r", "", $raw));

$stmts = [];
$buf = '';
foreach ($lines as $line) {
    $t = trim($line);
    if ($t === '' || str_starts_with($t, '--')) {
        continue;
    }
    $buf .= $line . "\n";
    if (str_ends_with(rtrim($t), ';')) {
        $stmts[] = trim($buf);
        $buf = '';
    }
}
if (trim($buf) !== '') {
    $stmts[] = trim($buf);
}

// columns the script adds, grouped by table (used to rebuild "before" schema)
$addCols = [];
$addIdx = [];
$curTable = null;
foreach ($stmts as $s) {
    if (preg_match('/ALTER TABLE `([a-z_]+)`/i', $s, $m)) {
        $curTable = $m[1];
        preg_match_all('/ADD COLUMN `([a-z_0-9]+)`/i', $s, $mm);
        foreach ($mm[1] as $col) {
            $addCols[$curTable][] = $col;
        }
        preg_match_all('/ADD\s+(?:UNIQUE\s+)?KEY\s+`([a-z_0-9]+)`/i', $s, $mi);
        foreach ($mi[1] as $idx) {
            $addIdx[$curTable][] = $idx;
        }
        continue;
    }
    $curTable = null;
}

echo "parsed statements: " . count($stmts) . "\n";
foreach ($addCols as $t => $cols) {
    echo "  + {$t}: " . count($cols) . " columns\n";
}

// ---------------------------------------------------------------
// 2. build shadow schema
// ---------------------------------------------------------------
function dropShadow(PDO $pdo, array $tables): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $shadow) {
        $pdo->exec("DROP TABLE IF EXISTS `{$shadow}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

dropShadow($pdo, array_values($tables));

$fail = [];
foreach ($preexisting as $t) {
    $shadow = $tables[$t];
    try {
        $pdo->exec("CREATE TABLE `{$shadow}` LIKE `{$t}`");
        // rebuild "before migration" structure: drop the columns / indexes the script adds
        foreach ($addCols[$t] ?? [] as $col) {
            try {
                $pdo->exec("ALTER TABLE `{$shadow}` DROP COLUMN `{$col}`");
            } catch (Throwable $e) {
                // already absent: fine
            }
        }
        foreach ($addIdx[$t] ?? [] as $idx) {
            try {
                $pdo->exec("ALTER TABLE `{$shadow}` DROP INDEX `{$idx}`");
            } catch (Throwable $e) {
                // already absent: fine
            }
        }
        echo "shadow created: {$shadow}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "shadow {$shadow} FAIL: {$e->getMessage()}\n");
        exit(2);
    }
}

// group row required by the config INSERT
try {
    $pdo->exec("INSERT INTO `{$tables['system_parameter_group']}` SELECT * FROM `system_parameter_group` WHERE `group` = 'huifu'");
} catch (Throwable $e) {
    fwrite(STDERR, "copy config group FAIL: {$e->getMessage()}\n");
    exit(2);
}

// ---------------------------------------------------------------
// 3. replay with rewritten table names
// ---------------------------------------------------------------
$pdo->exec('SET SESSION sql_mode = CONCAT(@@sql_mode, ",STRICT_ALL_TABLES")');

$okCount = 0;
foreach ($stmts as $i => $stmt) {
    $run = $stmt;
    foreach ($tables as $real => $shadow) {
        $run = str_replace("`{$real}`", "`{$shadow}`", $run);
    }
    try {
        $pdo->exec($run);
        $okCount++;
        if ($verbose) {
            printf("  OK   #%02d %s\n", $i + 1, preg_replace('/\s+/', ' ', substr($run, 0, 80)));
        }
    } catch (Throwable $e) {
        $fail[] = 'stmt#' . ($i + 1) . ' ' . preg_replace('/\s+/', ' ', substr($run, 0, 70))
            . ' :: ' . substr($e->getMessage(), 0, 120);
        printf("  FAIL #%02d %s\n", $i + 1, substr($e->getMessage(), 0, 120));
    }
}
printf("replay: %d/%d statements OK\n", $okCount, count($stmts));

// ---------------------------------------------------------------
// 4. assertions
// ---------------------------------------------------------------
$checks = [];
$add = function (string $name, bool $ok, string $detail = '') use (&$checks) {
    $checks[] = [$name, $ok, $detail];
};

$colsOf = function (string $shadow) use ($pdo): array {
    $st = $pdo->prepare("SELECT COLUMN_NAME,IS_NULLABLE,COLUMN_DEFAULT,COLUMN_COMMENT,COLUMN_TYPE
                         FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
    $st->execute([$shadow]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[$r['COLUMN_NAME']] = $r;
    }
    return $out;
};
$idxOf = function (string $shadow) use ($pdo): array {
    $st = $pdo->prepare("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
    $st->execute([$shadow]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
};

// 4.1 new tables exist with expected column counts
foreach (['user_huifu' => 22, 'huifu_trade_log' => 16, 'huifu_reconcile_diff' => 14] as $t => $want) {
    $cols = $colsOf($tables[$t]);
    $add("{$t} exists with {$want} columns", count($cols) === $want, 'got ' . count($cols));
}

// 4.2 every column of the three new tables has a comment
foreach (['user_huifu', 'huifu_trade_log', 'huifu_reconcile_diff'] as $t) {
    $cols = $colsOf($tables[$t]);
    $empty = array_keys(array_filter($cols, fn($c) => $c['COLUMN_COMMENT'] === ''));
    $add("{$t} all columns commented", $empty === [], $empty ? 'missing: ' . implode(',', $empty) : '');
}

// 4.3 added columns exist and are commented
foreach ($addCols as $t => $cols) {
    $have = $colsOf($tables[$t]);
    foreach ($cols as $c) {
        $add("{$t}.{$c} present", isset($have[$c]));
        if (isset($have[$c])) {
            $add("{$t}.{$c} commented", $have[$c]['COLUMN_COMMENT'] !== '');
        }
    }
}

// 4.4 unique-index columns must be nullable (empty string collides)
$fw = $colsOf($tables['finance_withdraw']);
foreach (['pay_req_seq_id', 'cash_req_seq_id', 'client_token'] as $c) {
    $add("finance_withdraw.{$c} nullable", ($fw[$c]['IS_NULLABLE'] ?? '') === 'YES');
}
$add('user_huifu.cert_no_hash nullable=NO', ($colsOf($tables['user_huifu'])['cert_no_hash']['IS_NULLABLE'] ?? '') === 'NO');

// 4.5 indexes
$fwIdx = $idxOf($tables['finance_withdraw']);
foreach (['uk_pay_req', 'uk_cash_req', 'uk_uid_token', 'idx_remit'] as $idx) {
    $add("index {$idx}", in_array($idx, $fwIdx, true));
}
$tlIdx = $idxOf($tables['huifu_trade_log']);
$add('index uk_req_attempt', in_array('uk_req_attempt', $tlIdx, true));

// 4.6 configs and cron
$cfgCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$tables['system_parameter']}` WHERE `field` LIKE 'huifu\\_%'")->fetchColumn();
$add('14 huifu config rows', $cfgCount === 14, 'got ' . $cfgCount);

// 4.6b admin permission nodes (5 buttons must exist, else 后台 403)
$menuRoutes = ['adminWithdrawSync', 'adminWithdrawResend', 'adminWithdrawFinish', 'adminWithdrawPauseStatus', 'adminWithdrawPause', 'adminReconcileList', 'adminReconcileClose'];
$in = implode(',', array_map(fn($r) => "'" . $r . "'", $menuRoutes));
$menuCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$tables['system_menus']}` WHERE `route` IN ({$in}) AND `del_time` IS NULL")->fetchColumn();
$add('7 admin menu nodes', $menuCount === 7, 'got ' . $menuCount);
$cronCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$tables['system_settlement']}` WHERE `code` = 'huifu_withdraw_poll'")->fetchColumn();
$add('cron huifu_withdraw_poll registered', $cronCount === 1, 'got ' . $cronCount);

// 4.7 no empty string left in unique columns
$emptySeq = (int)$pdo->query("SELECT COUNT(*) FROM `{$tables['finance_withdraw']}`
                              WHERE pay_req_seq_id='' OR cash_req_seq_id=''")->fetchColumn();
$add('no empty string in unique seq columns', $emptySeq === 0, 'rows: ' . $emptySeq);

// 4.8 payment channel default
$ch = $fw['channel'] ?? null;
$add('finance_withdraw.channel default manual', $ch !== null && $ch['COLUMN_DEFAULT'] === 'manual');

// 4.9 code -> db: every field written by Db::table('x')->update/insert must exist in x
//      (catches the class of bug where code writes update_time but the table lacks it)
$scanFiles = [
    $root . '/app/common/service/finance/HuifuWithdrawService.php',
    $root . '/app/common/service/finance/HuifuPayoutNotifyService.php',
    $root . '/app/common/service/finance/WithdrawAccountService.php',
    $root . '/app/common/service/huifu/HuifuPayoutService.php',
    $root . '/app/common/service/huifu/HuifuAccountService.php',
];
$scanned = 0;
$pairs = 0;
foreach ($scanFiles as $srcFile) {
    if (!is_file($srcFile)) {
        continue;
    }
    $src = file_get_contents($srcFile);
    preg_match_all("/Db::table\(\s*'([a-z_0-9]+)'\s*\)(.*?);/s", $src, $blocks, PREG_SET_ORDER);
    foreach ($blocks as $block) {
        $table = $block[1];
        preg_match_all("/'([a-z_0-9]+)'\s*=>/", $block[2], $km);
        $fields = array_values(array_unique($km[1]));
        if ($fields === []) {
            continue;
        }
        $have = $colsOf($table);
        if ($have === []) {
            continue; // table not created by this script (users / system_*), skip
        }
        $scanned++;
        $missing = [];
        foreach ($fields as $fld) {
            $pairs++;
            if (!isset($have[$fld])) {
                $missing[] = $fld;
            }
        }
        $add(
            'code->db ' . $table . ' (' . count($fields) . ' fields)',
            $missing === [],
            $missing ? 'missing: ' . implode(',', $missing) : ''
        );
    }
}
$add('code->db scan covered blocks', $scanned > 0, 'blocks=' . $scanned . ', fields=' . $pairs);

// ---------------------------------------------------------------
// 5. report
// ---------------------------------------------------------------
echo "\n=== assertions ===\n";
$failed = 0;
foreach ($checks as [$name, $ok, $detail]) {
    if (!$ok) {
        $failed++;
    }
    printf("%s %s%s\n", $ok ? 'PASS' : 'FAIL', $name, (!$ok && $detail !== '') ? ' (' . $detail . ')' : '');
}
if ($fail) {
    echo "\n=== statement failures ===\n";
    foreach ($fail as $f) {
        echo "  {$f}\n";
    }
}
printf("\nsummary: %d checks, %d failed; %d/%d statements ok\n",
    count($checks), $failed, $okCount, count($stmts));

// ---------------------------------------------------------------
// 6. cleanup
// ---------------------------------------------------------------
if ($keep) {
    echo "shadow tables kept: " . implode(',', array_values($tables)) . "\n";
} else {
    dropShadow($pdo, array_values($tables));
}

exit(($failed === 0 && $fail === []) ? 0 : 1);
