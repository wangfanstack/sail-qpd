<?php
/**
 * 支付安全密码校验 —— 集成回归测试
 * ---------------------------------------------------------------------------
 * 目标：验证商品支付环节「交易密码」严格生效，覆盖以下修复点：
 *   1. 正确密码 → 支付成功
 *   2. 错误密码 → 返回「交易密码错误」，订单保持未支付
 *   3. 空密码   → 返回「交易密码不能为空」
 *   4. 表单提交（payment 元素为 JSON 字符串，历史上被 json_decode 解码成对象
 *      导致 $item[0]/[2] 读空、校验被整体跳过）-> 现在错误密码仍被拦截（核心回归）
 *   5. 金额为 null 的余额支付 [coin_id, null, null]（用户报告的确切形态）-> 触发条件改为
 *      基于「非外部币种」而非「金额>0」，错误密码仍被拦截（核心回归）
 *
 * 前置条件（需已执行 mall_2601.sql 初始化，且存在测试账号与未支付订单）：
 *   TEST_BASE_URL      测试基址，默认 http://127.0.0.1:8294
 *   TEST_API_USER      测试账号（用户名或手机号，需已设置交易密码且有余额）
 *   TEST_API_PASS      测试账号登录密码
 *   TEST_ORDER_SN      一笔未支付的商城订单号（order_sn）
 *   TEST_COIN_ID       用于支付的「余额/账户类」币种 ID（非 outside_coin 外部币种）
 *   TEST_AMOUNT        该币种支付金额（需 ≤ 订单待付且 ≤ 账户余额）
 *   TEST_SAFE_PWD      测试账号正确的交易密码
 *   TEST_WRONG_PWD     故意错误的交易密码
 *   TEST_AUTO_START    是否自动拉起 webman（1/0），默认 1
 *   TEST_STARTUP_WAIT  等待服务就绪最大秒数，默认 40
 *   TEST_KEEP_SERVER   测试结束后是否保留已启动服务（1/0），默认 0
 *
 * 退出码：0 = 全部通过，1 = 存在失败用例，2 = 环境/前置条件不满足（无法执行）
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

/* ============================ 配置 ============================ */
$projectRoot = dirname(__DIR__);
$requiredEnv = ['TEST_API_USER', 'TEST_API_PASS', 'TEST_ORDER_SN', 'TEST_COIN_ID', 'TEST_AMOUNT', 'TEST_SAFE_PWD', 'TEST_WRONG_PWD'];
$missing = [];
foreach ($requiredEnv as $k) {
    if (getenv($k) === false || getenv($k) === '') {
        $missing[] = $k;
    }
}
if ($missing) {
    echo "✗ 缺少必需环境变量（无法执行）：" . implode('、', $missing) . PHP_EOL;
    echo "  请参照文件头注释设置后重试。" . PHP_EOL;
    exit(2);
}

$config = [
    'base_url'     => rtrim(getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8294', '/'),
    'api_user'     => getenv('TEST_API_USER'),
    'api_pass'     => getenv('TEST_API_PASS'),
    'order_sn'     => getenv('TEST_ORDER_SN'),
    'coin_id'      => (int) getenv('TEST_COIN_ID'),
    'amount'       => (string) getenv('TEST_AMOUNT'),
    'safe_pwd'     => getenv('TEST_SAFE_PWD'),
    'wrong_pwd'    => getenv('TEST_WRONG_PWD'),
    'auto_start'   => filter_var(getenv('TEST_AUTO_START') ?: '1', FILTER_VALIDATE_BOOLEAN),
    'startup_wait' => (int) (getenv('TEST_STARTUP_WAIT') ?: 40),
    'keep_server'  => filter_var(getenv('TEST_KEEP_SERVER') ?: '0', FILTER_VALIDATE_BOOLEAN),
];

/* ============================ 颜色输出 ============================ */
const C_RESET = "\033[0m", C_RED = "\033[31m", C_GREEN = "\033[32m", C_YELLOW = "\033[33m", C_CYAN = "\033[36m", C_BOLD = "\033[1m";
function c(string $t, string $color): string { return $color . $t . C_RESET; }
function line(string $t = ''): void { echo $t . PHP_EOL; }
function section(string $title): void { line(); line(c('▶ ' . $title, C_BOLD . C_CYAN)); }

/* ============================ HTTP 客户端 ============================ */
/**
 * @return array{code:int,status:int,body:string,error:string}
 */
function http_request(string $method, string $url, array $post = [], string $authToken = '', bool $jsonBody = false): array
{
    $ch = curl_init();
    $headers = ['Expect:'];
    if ($authToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $authToken;
    }
    $options = [
        CURLOPT_URL            => $url,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => $headers,
    ];
    if (strtoupper($method) === 'POST') {
        if ($jsonBody) {
            $options[CURLOPT_POSTFIELDS] = json_encode($post, JSON_UNESCAPED_UNICODE);
            $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        } else {
            $options[CURLOPT_POSTFIELDS] = http_build_query($post);
            $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
        }
    }
    curl_setopt_array($ch, $options);

    $raw    = (string) curl_exec($ch);
    $errNo  = curl_errno($ch);
    $errMsg = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($errNo !== 0) {
        return ['code' => $errNo, 'status' => 0, 'body' => '', 'error' => $errMsg];
    }
    $body = substr($raw, $headerSize);
    return ['code' => 0, 'status' => $status, 'body' => $body, 'error' => ''];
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
    $cwd = getcwd(); chdir($projectRoot);
    @exec('php start.php start -d > /dev/null 2>&1', $out, $code);
    chdir($cwd);
    return $code === 0;
}
function stop_server(string $projectRoot): void
{
    $cwd = getcwd(); chdir($projectRoot);
    @exec('php start.php stop > /dev/null 2>&1');
    chdir($cwd);
}
function wait_for_server(string $baseUrl, int $maxWait): bool
{
    $deadline = time() + $maxWait;
    while (time() < $deadline) {
        if (is_port_open($baseUrl)) {
            $probe = http_request('GET', $baseUrl . '/api/pay/payment?order_sn=probe');
            if ($probe['status'] > 0) return true;
        }
        sleep(1);
    }
    return false;
}

/* ============================ 断言 ============================ */
function assert_case(string $name, bool $pass, string $detail): array
{
    $tag = $pass ? c('PASS', C_GREEN) : c('FAIL', C_RED);
    line(sprintf('  [%s] %s  %s', $tag, $name, $detail));
    return ['name' => $name, 'pass' => $pass, 'detail' => $detail];
}

/* ============================ 支付提交封装 ============================ */
/**
 * @param string $paymentFormat 'json'（payment 为数组，JSON 体）| 'form'（payment 元素为 JSON 字符串，表单体）
 * @param array|null $paymentItem 自定义 payment 项；默认 [coin_id, 0, amount]
 */
function pay_submit(array $cfg, string $authToken, string $safePwd, string $paymentFormat, ?array $paymentItem = null): array
{
    $paymentItem = $paymentItem ?? [$cfg['coin_id'], 0, $cfg['amount']];
    if ($paymentFormat === 'json') {
        $post = [
            'payment_type' => 'shop',
            'order_sn'     => $cfg['order_sn'],
            'payment'      => [$paymentItem],
            'safe_pwd'     => $safePwd,
        ];
        $resp = http_request('POST', $cfg['base_url'] . '/api/pay/submit', $post, $authToken, true);
    } else {
        // 表单提交：每个 payment 元素是一个 JSON 字符串（历史上被解码成对象 -> 校验被跳过）
        $post = [
            'payment_type'  => 'shop',
            'order_sn'      => $cfg['order_sn'],
            'payment[0]'    => json_encode($paymentItem),
            'safe_pwd'      => $safePwd,
        ];
        $resp = http_request('POST', $cfg['base_url'] . '/api/pay/submit', $post, $authToken, false);
    }
    $json = json_decode($resp['body'], true) ?: [];
    return [
        'http_status' => $resp['status'],
        'code'        => $json['code'] ?? null,
        'msg'         => $json['msg'] ?? ($resp['error'] ?: '无响应体'),
        'raw'         => $resp['body'],
    ];
}

/* ============================ 主流程 ============================ */
function main(array $cfg, string $projectRoot): int
{
    line(c('支付安全密码校验集成测试', C_BOLD . C_CYAN));
    line(c('基址：' . $cfg['base_url'] . '  订单：' . $cfg['order_sn'] . '  币种：' . $cfg['coin_id'], C_YELLOW));

    $GLOBALS['_we_started']  = false;
    $GLOBALS['_keep_server'] = $cfg['keep_server'];
    $GLOBALS['_proj_root']   = $projectRoot;
    register_shutdown_function(static function () {
        if (!empty($GLOBALS['_we_started']) && empty($GLOBALS['_keep_server'])) {
            stop_server($GLOBALS['_proj_root']);
        }
    });

    /* ---- 1. 服务就绪 ---- */
    section('1. 服务就绪检查');
    $weStarted = false;
    if (is_port_open($cfg['base_url'])) {
        line('检测到服务已在运行，跳过自动拉起。');
    } elseif ($cfg['auto_start']) {
        line('尝试自动拉起 webman 服务 ...');
        if (!start_server($projectRoot)) {
            line(c('✗ 服务拉起失败，请手动启动后重试（php start.php start）。', C_RED));
            return 2;
        }
        $weStarted = true; $GLOBALS['_we_started'] = true;
        line('已发送启动命令，等待服务就绪 ...');
    } else {
        line(c('✗ 服务未运行且已禁用自动拉起（TEST_AUTO_START=0）。', C_RED));
        return 2;
    }
    if (!wait_for_server($cfg['base_url'], $cfg['startup_wait'])) {
        line(c('✗ 服务在 ' . $cfg['startup_wait'] . 's 内未就绪。', C_RED));
        if ($weStarted && !$cfg['keep_server']) { stop_server($projectRoot); }
        return 2;
    }
    line(c('✓ 服务已就绪。', C_GREEN));

    /* ---- 2. API 登录获取 token ---- */
    section('2. API 登录（获取鉴权 token）');
    $loginResp = http_request('POST', $cfg['base_url'] . '/api/login', [
        'username' => $cfg['api_user'],
        'password' => $cfg['api_pass'],
    ], '', false);
    $token = '';
    if ($loginResp['status'] === 200) {
        $lj = json_decode($loginResp['body'], true);
        if (isset($lj['code']) && $lj['code'] == 0 && !empty($lj['data']['token'])) {
            $token = $lj['data']['token'];
        } else {
            $msg = $lj['msg'] ?? '未知错误';
        }
    }
    if ($token === '') {
        line(c('✗ 登录失败：' . ($msg ?? ('HTTP ' . $loginResp['status'])), C_RED));
        line('  请确认 TEST_API_USER / TEST_API_PASS，且账号已设置登录密码。');
        if ($weStarted && !$cfg['keep_server']) { stop_server($projectRoot); }
        return 2;
    }
    line(c('✓ 登录成功，已获取 token。', C_GREEN));

    /* ---- 3. 执行支付密码场景（失败用例先跑，避免占用订单；成功用例最后跑） ---- */
    section('3. 支付密码校验场景');
    $results = [];

    // S1: 错误密码（JSON 数组 payment）
    $r = pay_submit($cfg, $token, $cfg['wrong_pwd'], 'json');
    $ok = ($r['code'] != 0) && stripos($r['msg'], '交易密码错误') !== false;
    $results[] = assert_case('S1 错误密码(JSON体)', $ok,
        $ok ? '已拦截' : ('期望「交易密码错误」，实际 code=' . var_export($r['code'], true) . ' msg=' . $r['msg']));

    // S2: 空密码（JSON 数组 payment）
    $r = pay_submit($cfg, $token, '', 'json');
    $ok = ($r['code'] != 0) && stripos($r['msg'], '交易密码不能为空') !== false;
    $results[] = assert_case('S2 空密码(JSON体)', $ok,
        $ok ? '已拦截' : ('期望「交易密码不能为空」，实际 code=' . var_export($r['code'], true) . ' msg=' . $r['msg']));

    // S3: 错误密码（表单提交，payment 元素为 JSON 字符串）—— 核心回归：历史上此处绕过校验
    $r = pay_submit($cfg, $token, $cfg['wrong_pwd'], 'form');
    $ok = ($r['code'] != 0) && stripos($r['msg'], '交易密码错误') !== false;
    $results[] = assert_case('S3 错误密码(表单JSON字符串-核心回归)', $ok,
        $ok ? '已拦截' : ('期望「交易密码错误」，实际 code=' . var_export($r['code'], true) . ' msg=' . $r['msg']));

    // S4: 正确密码（JSON 数组 payment）—— 最后执行，会真实支付该订单
    $r = pay_submit($cfg, $token, $cfg['safe_pwd'], 'json');
    $ok = ($r['code'] == 0);
    $results[] = assert_case('S4 正确密码(JSON体)', $ok,
        $ok ? '支付成功' : ('期望支付成功，实际 code=' . var_export($r['code'], true) . ' msg=' . $r['msg']));

    // S5: 金额为 null 的余额支付 [coin_id, null, null]—— 用户报告的确切形态，
    //     交易密码触发应基于币种类型而非金额>0，故错误密码仍须被拦截。
    $r = pay_submit($cfg, $token, $cfg['wrong_pwd'], 'json', [$cfg['coin_id'], null, null]);
    $ok = ($r['code'] != 0) && stripos($r['msg'], '交易密码错误') !== false;
    $results[] = assert_case('S5 错误密码(金额null,核心回归)', $ok,
        $ok ? '已拦截' : ('期望「交易密码错误」，实际 code=' . var_export($r['code'], true) . ' msg=' . $r['msg']));

    /* ---- 4. 报告 ---- */
    section('4. 测试报告');
    $total = count($results);
    $passed = 0; foreach ($results as $x) { if ($x['pass']) { $passed++; } }
    line(sprintf('  %-40s | %s', '场景', '结果'));
    line('  ' . str_repeat('-', 60));
    foreach ($results as $x) {
        line(sprintf('  %-40s | %s', $x['name'], $x['pass'] ? c('PASS', C_GREEN) : c('FAIL', C_RED)));
    }
    line('  ' . str_repeat('-', 60));
    $summary = sprintf('  合计 %d 个场景，通过 %d，失败 %d', $total, $passed, $total - $passed);
    line($passed === $total ? c('  ' . $summary . '  ✓ 全部通过', C_GREEN) : c('  ' . $summary . '  ✗ 存在失败', C_RED));

    if ($weStarted && !$cfg['keep_server']) { stop_server($projectRoot); }

    return ($passed === $total) ? 0 : 1;
}

exit(main($config, $projectRoot));
