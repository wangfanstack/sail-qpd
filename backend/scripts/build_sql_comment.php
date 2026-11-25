<?php
/**
 * Inject Chinese COMMENTs into sql/add_withdraw_huifu.sql
 *
 * Why a script instead of editing SQL by hand:
 *   long multi-byte lines get truncated on some editors/terminals; keeping the
 *   SQL template pure ASCII and injecting comments from trusted sources
 *   (docs DDL + live system_parameter rows) guarantees byte integrity.
 *
 * Sources (priority):
 *   1) docs/Huifu withdrawal plan  -> CREATE/ALTER DDL COMMENT strings
 *   2) sql/huifu_comments.tsv      -> manual supplements (tab: table.field<TAB>comment)
 *   3) live DB                     -> config names/tips, cron name/about, table comments
 *
 * Usage: php scripts/build_sql_comment.php [--check]
 *   --check  only report coverage, do not write file
 */

require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$root    = dirname(__DIR__);
$template = $root . '/sql/add_withdraw_huifu.sql';
$extraTsv = $root . '/sql/huifu_comments.tsv';
$checkOnly = in_array('--check', $argv, true);

// overwrite existing comments when --force is given
$force = in_array('--force', $argv, true);

// optional fallback comment for fields the doc does not describe
$fallback = '';
foreach ($argv as $a) {
    if (str_starts_with($a, '--fallback-file=')) {
        $p = substr($a, 16);
        if (is_file($p)) {
            $fallback = trim((string)file_get_contents($p));
        }
    } elseif (str_starts_with($a, '--fallback=')) {
        $fallback = substr($a, 11);
    }
}
if ($fallback !== '' && !mb_check_encoding($fallback, 'UTF-8')) {
    fwrite(STDERR, "ABORT: fallback text is not valid utf8\n");
    exit(2);
}

/**
 * Append COMMENT before trailing comma / AFTER clause.
 * MySQL requires: type ... COMMENT 'x' AFTER `col`   (comment BEFORE after)
 */
function addComment(string $line, string $cmt): string
{
    $hasComma = str_ends_with(rtrim($line), ',');
    $base = rtrim($line);
    if ($hasComma) {
        $base = substr($base, 0, -1);
    }
    if (preg_match('/^(.*?)(\s+AFTER\s+`[a-z_0-9]+`)\s*$/i', $base, $m)) {
        $base = $m[1] . " COMMENT '" . $cmt . "'" . $m[2];
    } else {
        $base = rtrim($base) . " COMMENT '" . $cmt . "'";
    }
    return $base . ($hasComma ? ',' : '');
}

// locate the plan doc without hardcoding non-ASCII path
$docFile = '';
foreach (glob($root . '/docs/*.md') ?: [] as $f) {
    $head = (string)file_get_contents($f);
    if (str_contains($head, 'user_huifu') && str_contains($head, 'ALTER TABLE `finance_withdraw`')) {
        $docFile = $f;
        break;
    }
}
echo 'doc: ' . ($docFile !== '' ? basename($docFile) : '(not found)') . "\n";

// ---------------------------------------------------------------
// 1. parse COMMENT map from doc DDL blocks
// ---------------------------------------------------------------
$map = [];       // table => field => comment
$tableComment = []; // table => comment
$cur = null;
$inAlter = false;

$docLines = is_file($docFile) ? explode("\n", str_replace("\r", "", (string)file_get_contents($docFile))) : [];
foreach ($docLines as $line) {
    if (preg_match('/CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([a-z_]+)`/i', $line, $m)) {
        $cur = strtolower($m[1]);
        $inAlter = false;
        continue;
    }
    if (preg_match('/ALTER TABLE `([a-z_]+)`/i', $line, $m)) {
        $cur = strtolower($m[1]);
        $inAlter = true;
        continue;
    }
    if ($inAlter && str_contains($line, ';')) {
        $inAlter = false;
    }
    if ($cur === null) {
        continue;
    }
    // table comment: ) ENGINE=... COMMENT='xxx';
    if (preg_match('/^\s*\)\s*ENGINE.*COMMENT=\'([^\']+)\'/i', $line, $m)) {
        $tableComment[$cur] = $m[1];
        continue;
    }
    // field/column comment
    if (preg_match('/^\s*(?:ADD COLUMN|MODIFY COLUMN)?\s*`([a-z_0-9]+)`.*?COMMENT\s+\'([^\']+)\'/i', $line, $m)) {
        $map[$cur][$m[1]] = $m[2];
    }
}

// drop broken (non-UTF8) comments: some doc blocks were truncated in the past
$dropped = 0;
foreach ($map as $t => $fs) {
    foreach ($fs as $f => $c) {
        if (!mb_check_encoding((string)$c, 'UTF-8')) {
            unset($map[$t][$f]);
            $dropped++;
        }
    }
}
foreach ($tableComment as $t => $c) {
    if (!mb_check_encoding((string)$c, 'UTF-8')) {
        unset($tableComment[$t]);
        $dropped++;
    }
}
if ($dropped) {
    echo "dropped broken comments: {$dropped}\n";
}

// ---------------------------------------------------------------
// 2. merge manual supplements
// ---------------------------------------------------------------
if (is_file($extraTsv)) {
    foreach (explode("\n", str_replace("\r", "", (string)file_get_contents($extraTsv))) as $l) {
        if (trim($l) === '' || str_starts_with(trim($l), '#')) {
            continue;
        }
        $parts = explode("\t", $l);
        if (count($parts) < 2) {
            continue;
        }
        $key = trim($parts[0]);
        $cmt = trim($parts[1]);
        if (str_contains($key, '.')) {
            [$t, $f] = explode('.', $key, 2);
            $map[strtolower($t)][$f] = $cmt;
        } elseif ($cur !== null) {
            $map[$cur][$key] = $cmt;
        }
    }
}

// ---------------------------------------------------------------
// 3. live DB values for config placeholders / table comments
// ---------------------------------------------------------------
$dbVals = [];
try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $_ENV['DB_HOST'], $_ENV['DB_PORT'], $_ENV['DB_NAME']),
        $_ENV['DB_USER'], $_ENV['DB_PASSWORD'] ?? 'hyking2026',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $cfgKey = [
        'N_SWITCH' => 'huifu_withdrawEnable',
        'N_RATIO' => 'huifu_withdrawRatio',
        'N_WHITE' => 'huifu_withdrawWhiteUids',
        'N_RESEND' => 'huifu_resendMax',
        'N_CASHTYPE' => 'huifu_cashType',
        'N_SINGLE' => 'huifu_singleLimit',
        'N_DAILY' => 'huifu_dailyLimit',
        'N_OPENPID' => 'huifu_openProductId',
        'N_PAYPID' => 'huifu_payProductId',
        'N_CASHPID' => 'huifu_cashProductId',
        'N_QUERYPID' => 'huifu_queryProductId',
        'N_NOTIFY' => 'huifu_payoutNotifyUrl',
        'N_TRANSFER' => 'huifu_transferType',
    ];
    $st = $pdo->prepare('SELECT `name`,`tips` FROM system_parameter WHERE `field`=? LIMIT 1');
    foreach ($cfgKey as $ph => $field) {
        $st->execute([$field]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $dbVals[$ph] = (string)$row['name'];
            $dbVals['P_' . substr($ph, 2)] = (string)$row['tips'];
        }
    }
    $cron = $pdo->query("SELECT `name`,`about` FROM system_settlement WHERE `code`='huifu_withdraw_poll' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($cron) {
        $dbVals['N_CRON'] = (string)$cron['name'];
        $dbVals['P_CRON'] = (string)$cron['about'];
    }
    // existing table comments (fallback when doc lacks them)
    $st = $pdo->prepare('SELECT TABLE_NAME,TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?,?)');
    $st->execute(['user_huifu', 'huifu_trade_log', 'huifu_reconcile_diff']);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $t = strtolower($r['TABLE_NAME']);
        if (!isset($tableComment[$t]) && (string)$r['TABLE_COMMENT'] !== '') {
            $dbVals['T_' . strtoupper($t)] = (string)$r['TABLE_COMMENT'];
        }
    }
} catch (\Throwable $e) {
    fwrite(STDERR, 'DB skipped: ' . $e->getMessage() . "\n");
}

// ---------------------------------------------------------------
// 4. walk template and inject
// ---------------------------------------------------------------
$lines = explode("\n", str_replace("\r", "", (string)file_get_contents($template)));
$out = [];
$cur = null;
$inAlter = false;
$uncovered = [];
$stats = ['field' => 0, 'table' => 0, 'placeholder' => 0, 'missing' => 0, 'fallback' => 0];
$fallbackFields = [];

foreach ($lines as $line) {
    if (preg_match('/CREATE TABLE IF NOT EXISTS `([a-z_]+)`/i', $line, $m)) {
        $cur = strtolower($m[1]);
        $inAlter = false;
        $out[] = $line;
        continue;
    }
    if (preg_match('/ALTER TABLE `([a-z_]+)`/i', $line, $m)) {
        $cur = strtolower($m[1]);
        $inAlter = true;
        $out[] = $line;
        continue;
    }

    // table comment placeholder
    if (preg_match("/COMMENT='(T_[A-Z_]+)'/", $line, $m)) {
        $ph = $m[1];
        $table = strtolower(substr($ph, 2));
        $cmt = $tableComment[$table] ?? ($dbVals[$ph] ?? '');
        if ($cmt !== '' && !mb_check_encoding($cmt, 'UTF-8')) { $cmt = ''; }
        if ($cmt !== '') {
            $line = str_replace("COMMENT='{$ph}'", "COMMENT='{$cmt}'", $line);
            $stats['table']++;
        } elseif ($fallback !== '') {
            $line = str_replace("COMMENT='{$ph}'", "COMMENT='{$fallback}'", $line);
            $stats['fallback']++;
        } else {
            $uncovered[] = "TABLE {$table}";
        }
        $out[] = $line;
        continue;
    }

    // field line
    $isField = $cur !== null && preg_match('/^\s*(?:ADD COLUMN|MODIFY COLUMN)?\s*`([a-z_0-9]+)`\s+/i', $line, $m);
    if ($isField) {
        $field = strtolower($m[1]);
        $cmt = $map[$cur][$field] ?? '';
        if ($cmt !== '' && !mb_check_encoding($cmt, 'UTF-8')) {
            $cmt = '';
        }
        $hasComment = str_contains(strtoupper($line), 'COMMENT');

        if ($cmt !== '' && (!$hasComment || $force)) {
            if ($hasComment) {
                // 先剥离旧注释，再按规范位置重新插入。
                // 直接替换内容会保留历史错误位置（AFTER x COMMENT 'y'），MySQL 报 1064
                $line = preg_replace("/\s*COMMENT\s+'[^']*'/", '', $line, 1);
            }
            $line = addComment($line, $cmt);
            $stats['field']++;
        } elseif (!$hasComment) {
            if ($fallback !== '') {
                $line = addComment($line, $fallback);
                $stats['fallback']++;
                $fallbackFields[] = "{$cur}.{$field}";
            } else {
                $uncovered[] = "{$cur}.{$field}";
                $stats['missing']++;
            }
        }
    }
    // config / cron placeholders (run after field comment injection)
    if (preg_match_all("/'([NP]_[A-Z]+)'/", $line, $mm)) {
        foreach ($mm[1] as $ph) {
            if (isset($dbVals[$ph]) && mb_check_encoding($dbVals[$ph], 'UTF-8')) {
                $line = str_replace("'{$ph}'", "'" . $dbVals[$ph] . "'", $line);
                $stats['placeholder']++;
            } else {
                $uncovered[] = "PLACEHOLDER {$ph}";
            }
        }
    }

    $out[] = $line;
    if ($inAlter && str_contains($line, ';')) {
        $inAlter = false;
    }
}

$result = implode("\n", $out) . "\n";
$badLine = 0;
foreach (explode("\n", str_replace("\r", "", $result)) as $l) {
    if ($l !== '' && !mb_check_encoding($l, 'UTF-8')) {
        $badLine++;
    }
}

echo "fields commented : {$stats['field']}\n";
echo "table comments   : {$stats['table']}\n";
echo "db placeholders  : {$stats['placeholder']}\n";
echo "uncovered items  : " . count($uncovered) . "\n";
if ($fallbackFields) {
    echo '---- fallback (' . count($fallbackFields) . ") ----\n";
    foreach ($fallbackFields as $f) { echo $f . "\n"; }
}
if ($uncovered) {
    echo "---- uncovered ----\n";
    foreach ($uncovered as $u) {
        echo $u . "\n";
    }
}
echo "invalid utf8 lines: {$badLine}\n";

if ($checkOnly) {
    file_put_contents('/tmp/hf_out.sql', $result);
    exit($uncovered || $badLine ? 1 : 0);
}
if ($badLine > 0) {
    fwrite(STDERR, "ABORT: invalid utf8 detected, file not written\n");
    exit(2);
}
file_put_contents($template, $result);
echo "written: {$template}\n";
exit($uncovered ? 1 : 0);
