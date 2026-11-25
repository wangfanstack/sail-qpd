<?php
/**
 * 商城活动后台页面访问自动化测试
 * ---------------------------------------------------------------------------
 * 目标：验证「商城活动」模块所有新增后台页面路由可正常访问（HTTP 200）、
 *       无报错、且核心 DOM 元素正常渲染。
 *
 * 覆盖页面（均为 GET HTML 页面）：
 *   1. 活动列表        /admin/mall/activity
 *   2. 新增活动        /admin/mall/activity/add
 *   3. 编辑活动        /admin/mall/activity/edit?id={TID}
 *   4. 商品配置        /admin/mall/activity/goods?id={TID}
 *   5. 发放记录        /admin/mall/activity/grantLog?id={TID}
 *   6. 数据统计        /admin/mall/activity/statistics
 *
 * 运行方式：
 *   php tests/activity_admin_pages_test.php
 *
 * 可选环境变量（均需已执行 sql/feature_activity.sql 完成菜单/表初始化）：
 *   TEST_BASE_URL      测试基址，默认 http://127.0.0.1:8294
 *   TEST_ADMIN_USER    后台管理员账号（建议为超级管理员，拥有全部菜单权限），默认 admin
 *   TEST_ADMIN_PASS    后台管理员密码，默认 123456
 *   TEST_AUTO_START    是否自动拉起 webman（1/0），默认 1
 *   TEST_STARTUP_WAIT  等待服务就绪的最大秒数，默认 40
 *   TEST_KEEP_SERVER   测试结束后是否保留已启动的服务（1/0），默认 0
 *
 * 退出码：0 = 全部通过，1 = 存在失败用例，2 = 环境/前置条件不满足（无法执行）
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

/* ============================ 配置 ============================ */
$projectRoot = dirname(__DIR__);
$config = [
    'base_url'      => getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8294',
    'admin_user'    => getenv('TEST_ADMIN_USER') ?: 'admin',
    'admin_pass'    => getenv('TEST_ADMIN_PASS') ?: '123456',
    'auto_start'    => filter_var(getenv('TEST_AUTO_START') ?: '1', FILTER_VALIDATE_BOOLEAN),
    'startup_wait'  => (int) (getenv('TEST_STARTUP_WAIT') ?: 40),
    'keep_server'   => filter_var(getenv('TEST_KEEP_SERVER') ?: '0', FILTER_VALIDATE_BOOLEAN),
];
$config['base_url'] = rtrim($config['base_url'], '/');

/* ============================ 颜色输出 ============================ */
const C_RESET = "\033[0m", C_RED = "\033[31m", C_GREEN = "\033[32m", C_YELLOW = "\033[33m", C_CYAN = "\033[36m", C_BOLD = "\033[1m";
function c(string $text, string $color): string { return $color . $text . C_RESET; }
function line(string $text = ''): void { echo $text . PHP_EOL; }
function section(string $title): void { line(); line(c('▶ ' . $title, C_BOLD . C_CYAN)); }

/* ============================ HTTP 客户端 ============================ */
/**
 * 发送 HTTP 请求（基于 cURL，自动维护 Cookie Jar）
 * @return array{code:int,status:int,body:string,headers:array,error:string}
 */
function http_request(string $method, string $url, array $post = [], string $cookieJar = ''): array
{
    $ch = curl_init();
    $options = [
        CURLOPT_URL            => $url,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => ['Expect:'],
    ];
    if ($cookieJar) {
        $options[CURLOPT_COOKIEFILE] = $cookieJar;
        $options[CURLOPT_COOKIEJAR]  = $cookieJar;
    }
    if (strtoupper($method) === 'POST') {
        $options[CURLOPT_POSTFIELDS] = http_build_query($post);
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
    }
    curl_setopt_array($ch, $options);

    $raw    = (string) curl_exec($ch);
    $errNo  = curl_errno($ch);
    $errMsg = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($errNo !== 0) {
        return ['code' => $errNo, 'status' => 0, 'body' => '', 'headers' => [], 'error' => $errMsg];
    }
    $headerPart = substr($raw, 0, $headerSize);
    $body       = substr($raw, $headerSize);
    $headers    = [];
    foreach (explode("\r\n", $headerPart) as $h) {
        if (($pos = strpos($h, ':')) !== false) {
            $headers[trim(substr($h, 0, $pos))][] = trim(substr($h, $pos + 1));
        }
    }
    return ['code' => 0, 'status' => $status, 'body' => $body, 'headers' => $headers, 'error' => ''];
}

/* ============================ 服务生命周期 ============================ */
function is_port_open(string $baseUrl): bool
{
    $host = parse_url($baseUrl, PHP_URL_HOST) ?: '127.0.0.1';
    $port = (int) (parse_url($baseUrl, PHP_URL_PORT) ?: 80);
    $fp = @fsockopen($host, $port, $errno, $errstr, 2);
    if ($fp) { fclose($fp); return true; }
    return false;
}

function start_server(string $projectRoot): bool
{
    $cwd = getcwd();
    chdir($projectRoot);
    $cmd = 'php start.php start -d > /dev/null 2>&1';
    @exec($cmd, $out, $code);
    chdir($cwd);
    return $code === 0;
}

function stop_server(string $projectRoot): void
{
    $cwd = getcwd();
    chdir($projectRoot);
    @exec('php start.php stop > /dev/null 2>&1');
    chdir($cwd);
}

function wait_for_server(string $baseUrl, int $maxWait): bool
{
    $deadline = time() + $maxWait;
    while (time() < $deadline) {
        if (is_port_open($baseUrl)) {
            // 再探测一次登录页可达，避免端口监听但 worker 未就绪的空窗
            $probe = http_request('GET', $baseUrl . '/admin/login');
            if ($probe['status'] > 0) {
                return true;
            }
        }
        sleep(1);
    }
    return false;
}

/* ============================ 断言工具 ============================ */
const ERROR_MARKERS = [
    '登录已过期', '无权限访问', 'Fatal error', 'Parse error', 'Uncaught',
    'SQLSTATE', 'Exception', 'Stack trace', 'Call to a member', 'Class not found',
];

function run_case(array $case, string $cookieJar, ?int $activityId): array
{
    $url = $case['url'];
    if ($activityId !== null && strpos($url, '{TID}') !== false) {
        $url = str_replace('{TID}', (string) $activityId, $url);
    }
    $resp = http_request('GET', $url, [], $cookieJar);

    $result = [
        'name'        => $case['name'],
        'url'         => $url,
        'http_status' => $resp['status'],
        'pass'        => true,
        'checks'      => [],
        'detail'      => '',
    ];

    // 1) HTTP 状态码
    $okStatus = ($resp['status'] === 200);
    $result['checks']['http_200'] = $okStatus;
    if (!$okStatus) {
        $result['pass'] = false;
        $result['detail'] = sprintf('HTTP 状态码为 %d（期望 200）%s', $resp['status'], $resp['error'] ? '，curl 错误：' . $resp['error'] : '');
        return $result;
    }

    $body = $resp['body'];

    // 2) 无报错标记
    $foundError = '';
    foreach (ERROR_MARKERS as $marker) {
        if (stripos($body, $marker) !== false) {
            $foundError = $marker;
            break;
        }
    }
    $result['checks']['no_error_marker'] = ($foundError === '');
    if ($foundError !== '') {
        $result['pass'] = false;
        $result['detail'] = '页面包含错误标记：' . $foundError;
        return $result;
    }

    // 3) 核心 DOM 元素
    $missing = [];
    foreach ($case['dom'] as $needle) {
        if (stripos($body, $needle) === false) {
            $missing[] = $needle;
        }
    }
    $result['checks']['dom_elements'] = empty($missing);
    if (!empty($missing)) {
        $result['pass'] = false;
        $result['detail'] = '缺少核心 DOM 元素：' . implode('、', $missing);
        return $result;
    }

    $result['detail'] = 'HTTP 200，无报错，核心 DOM 元素齐全';
    return $result;
}

/* ============================ 主流程 ============================ */
function main(array $config, string $projectRoot): int
{
    line(c('商城活动后台页面自动化测试', C_BOLD . C_CYAN));
    line(c('基址：' . $config['base_url'], C_YELLOW));

    /* 注册兜底停机：无论正常结束还是异常退出，均停掉自动拉起的服务 */
    $GLOBALS['_we_started']  = false;
    $GLOBALS['_keep_server'] = $config['keep_server'];
    $GLOBALS['_proj_root']   = $projectRoot;
    register_shutdown_function(static function () {
        if (!empty($GLOBALS['_we_started']) && empty($GLOBALS['_keep_server'])) {
            stop_server($GLOBALS['_proj_root']);
        }
    });

    /* ---- 1. 服务就绪 ---- */
    section('1. 服务就绪检查');
    $weStarted = false;
    if (is_port_open($config['base_url'])) {
        line('检测到服务已在运行，跳过自动拉起。');
    } elseif ($config['auto_start']) {
        line('尝试自动拉起 webman 服务 ...');
        if (!start_server($projectRoot)) {
            line(c('✗ 服务拉起失败，请手动启动后重试（php start.php start）。', C_RED));
            return 2;
        }
        $weStarted = true;
        $GLOBALS['_we_started'] = true;
        line('已发送启动命令，等待服务就绪 ...');
    } else {
        line(c('✗ 服务未运行且已禁用自动拉起（TEST_AUTO_START=0）。', C_RED));
        return 2;
    }

    if (!wait_for_server($config['base_url'], $config['startup_wait'])) {
        line(c('✗ 服务在 ' . $config['startup_wait'] . 's 内未就绪。', C_RED));
        if ($weStarted && !$config['keep_server']) { stop_server($projectRoot); }
        return 2;
    }
    line(c('✓ 服务已就绪。', C_GREEN));

    $cookieJar = tempnam(sys_get_temp_dir(), 'act_cookie_');
    register_shutdown_function(static function () use ($cookieJar) {
        if (is_file($cookieJar)) { @unlink($cookieJar); }
    });

    /* ---- 2. 登录获取会话 ---- */
    section('2. 管理员登录（获取会话 Cookie）');
    $loginUrl = $config['base_url'] . '/admin/login';
    $loginResp = http_request('POST', $loginUrl, [
        'username' => $config['admin_user'],
        'password' => $config['admin_pass'],
    ], $cookieJar);

    $loginOk = false;
    if ($loginResp['status'] === 200) {
        $json = json_decode($loginResp['body'], true);
        if (isset($json['code']) && $json['code'] == 0) {
            $loginOk = true;
        } else {
            $msg = $json['msg'] ?? '未知错误';
        }
    }
    if (!$loginOk) {
        line(c('✗ 登录失败：' . ($msg ?? ('HTTP ' . $loginResp['status'])), C_RED));
        line('  请确认 TEST_ADMIN_USER / TEST_ADMIN_PASS，且账号为超级管理员（拥有商城活动菜单权限）。');
        if ($weStarted && !$config['keep_server']) { stop_server($projectRoot); }
        return 2;
    }
    line(c('✓ 登录成功（账号：' . $config['admin_user'] . '）。', C_GREEN));

    /* ---- 3. 创建临时测试活动（供 edit/goods/grantLog 页面使用真实 id） ---- */
    section('3. 创建临时测试活动');
    $activityId = null;
    $createResp = http_request('POST', $config['base_url'] . '/admin/mall/activity/add', [
        'name'       => '自动化测试活动_' . date('YmdHis'),
        'type'       => 1,
        'status'     => 1,
        'sort'       => 0,
        'start_time' => (string) (msectime_safe()),
        'end_time'   => (string) (msectime_safe() + 86400000),
        'remark'     => '由自动化测试脚本创建，结束后自动删除',
    ], $cookieJar);
    if ($createResp['status'] === 200) {
        $cj = json_decode($createResp['body'], true);
        if (isset($cj['code']) && $cj['code'] == 0 && !empty($cj['data']['id'])) {
            $activityId = (int) $cj['data']['id'];
            line(c('✓ 临时活动创建成功，id = ' . $activityId, C_GREEN));
        } else {
            line(c('⚠ 创建临时活动失败：' . ($cj['msg'] ?? '未知错误') . '（将以 id=1 兜底，edit 页面可能返回错误）', C_YELLOW));
        }
    } else {
        line(c('⚠ 创建临时活动请求异常（HTTP ' . $createResp['status'] . '），将以 id=1 兜底。', C_YELLOW));
    }

    /* ---- 4. 页面路由访问测试 ---- */
    section('4. 页面路由访问测试');
    $cases = [
        [
            'name' => '活动列表',
            'url'  => $config['base_url'] . '/admin/mall/activity',
            'dom'  => ['id="currentTable"', 'lay-filter="currentTable"', 'data-auth-add', 'data-auth-adminActivityGoods'],
        ],
        [
            'name' => '新增活动',
            'url'  => $config['base_url'] . '/admin/mall/activity/add',
            'dom'  => ['lay-filter="component-form"', 'name="name"', 'lay-submit', '买商品送积分'],
        ],
        [
            'name' => '编辑活动',
            'url'  => $config['base_url'] . '/admin/mall/activity/edit?id={TID}',
            'dom'  => ['name="id"', 'name="name"', 'lay-filter="component-form"'],
        ],
        [
            'name' => '商品配置',
            'url'  => $config['base_url'] . '/admin/mall/activity/goods?id={TID}',
            'dom'  => ['id="goodsTable"', 'lay-filter="goodsTable"', 'id="activity_id"', 'id="btn-save"'],
        ],
        [
            'name' => '发放记录',
            'url'  => $config['base_url'] . '/admin/mall/activity/grantLog?id={TID}',
            'dom'  => ['id="currentTable"', 'data-auth-adminActivityGrantRetry', 'statusTpl'],
        ],
        [
            'name' => '数据统计',
            'url'  => $config['base_url'] . '/admin/mall/activity/statistics',
            'dom'  => ['id="total_activities"', 'id="trendChart"', 'id="byActivity"', 'echarts.js'],
        ],
    ];

    $results = [];
    foreach ($cases as $case) {
        $r = run_case($case, $cookieJar, $activityId);
        $results[] = $r;
        $tag  = $r['pass'] ? c('PASS', C_GREEN) : c('FAIL', C_RED);
        $http = $r['http_status'] ?: '-';
        line(sprintf('  [%s] %-10s %-4s  %s', $tag, $case['name'], 'HTTP ' . $http, $r['detail']));
    }

    /* ---- 5. 清理临时活动 ---- */
    section('5. 清理临时测试活动');
    if ($activityId !== null) {
        $delResp = http_request('POST', $config['base_url'] . '/admin/mall/activity/delete', ['id' => $activityId], $cookieJar);
        if ($delResp['status'] === 200) {
            $dj = json_decode($delResp['body'], true);
            if (isset($dj['code']) && $dj['code'] == 0) {
                line(c('✓ 临时活动 id=' . $activityId . ' 已删除。', C_GREEN));
            } else {
                line(c('⚠ 临时活动删除失败：' . ($dj['msg'] ?? '未知错误') . '（请手动清理）', C_YELLOW));
            }
        } else {
            line(c('⚠ 临时活动删除请求异常（HTTP ' . $delResp['status'] . '），请手动清理 id=' . $activityId, C_YELLOW));
        }
    } else {
        line(c('⚠ 未创建临时活动，无需清理。', C_YELLOW));
    }

    /* ---- 6. 报告 ---- */
    section('6. 测试报告');
    $total = count($results);
    $passed = 0;
    foreach ($results as $r) { if ($r['pass']) { $passed++; } }

    // 表格
    line(sprintf('  %-10s | %-8s | %-6s | %s', '页面', '结果', 'HTTP', '说明'));
    line('  ' . str_repeat('-', 70));
    foreach ($results as $r) {
        $tag = $r['pass'] ? c('PASS', C_GREEN) : c('FAIL', C_RED);
        line(sprintf('  %-10s | %-8s | %-6s | %s', $r['name'], $tag, (string)($r['http_status'] ?: '-'), $r['detail']));
    }
    line('  ' . str_repeat('-', 70));
    $summary = sprintf('  合计 %d 个页面，通过 %d，失败 %d', $total, $passed, $total - $passed);
    line($passed === $total ? c('  ' . $summary . '  ✓ 全部通过', C_GREEN) : c('  ' . $summary . '  ✗ 存在失败', C_RED));

    // JSON 报告
    $reportFile = $projectRoot . '/tests/activity_page_test_report.json';
    @file_put_contents($reportFile, json_encode([
        'time'      => date('Y-m-d H:i:s'),
        'base_url'  => $config['base_url'],
        'admin_user'=> $config['admin_user'],
        'summary'   => ['total' => $total, 'passed' => $passed, 'failed' => $total - $passed],
        'cases'     => $results,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    line(c('  详细 JSON 报告：' . $reportFile, C_YELLOW));

    /* ---- 7. 收尾 ---- */
    if ($weStarted && !$config['keep_server']) {
        line(c('停止测试期间启动的 webman 服务 ...', C_YELLOW));
        stop_server($projectRoot);
    }

    return ($passed === $total) ? 0 : 1;
}

function msectime_safe(): int
{
    return (int) (microtime(true) * 1000);
}

exit(main($config, $projectRoot));
