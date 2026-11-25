<?php
/**
 * 汇付（斗拱）网关诊断工具
 * ---------------------------------------------------------------------------
 * 两种模式，均可在服务器上用 PHP CLI 直接执行（不依赖框架与数据库）：
 *
 * 【模式一】连通性与报文格式探测（默认，无需密钥）
 *     php tests/huifu_api_probe.php
 *   输出：生产机出口 IP、网关连通性、不同报文形态的 HTTP 状态码与响应头。
 *   判读：HTTP 922 = 网关返回的"签名错误"（业务处理前的拒绝）。
 *
 * 【模式二】真实签名下单探测（定位密钥配对问题）
 *     php tests/huifu_api_probe.php --private-key=/path/priv.pem \
 *         --sys-id=6666000239888523 --product-id=EDUSTD --huifu-id=6666000245309612 \
 *         [--trade-type=T_APP] [--amount=0.01]
 *   输出：
 *     1) 由私钥推导出的「商户公钥」（单行 Base64）→ 与汇付控台的商户公钥逐字对比
 *     2) 按官方 SDK 算法签名（pop_empty_value + sort_dict + 紧凑 JSON + SHA256withRSA）
 *        并真实下单，打印 HTTP 状态码与响应体
 *   判读：
 *     - 仍为 922  → 签名校验未通过：私钥与控台登记的商户公钥不配对，或系统号/产品号有误
 *     - 返回 JSON → 网关已放行，报错即为真正的业务错误（看 resp_code / resp_desc）
 *
 * 注意：模式二会在汇付侧创建一笔未支付订单（金额默认 0.01，自然过期），仅用于诊断。
 * 退出码：0=探测完成；2=网关不可达；3=缺少必要参数
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

const GATEWAY = 'https://api.huifu.com';
const JSPAY_PATH = '/v3/trade/payment/jspay';

function line(string $s = ''): void
{
    echo $s . PHP_EOL;
}

function section(string $title): void
{
    line();
    line(str_repeat('=', 78));
    line($title);
    line(str_repeat('=', 78));
}

function opt(string $name, ?string $default = null): ?string
{
    $prefix = '--' . $name . '=';
    foreach ($_SERVER['argv'] ?? [] as $arg) {
        if (strpos($arg, $prefix) === 0) {
            return substr($arg, strlen($prefix));
        }
    }
    return $default;
}

/**
 * POST JSON 并返回诊断信息
 */
function postJson(string $url, string $body): array
{
    $headers = [];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json;charset=utf-8',
        'Accept: application/json',
        'signType: RSA',
        'User-Agent: mall-2601-huifu/1.0',
    ]);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, $raw) use (&$headers) {
        $t = trim($raw);
        if ($t !== '' && count($headers) < 30) {
            $headers[] = $t;
        }
        return strlen($raw);
    });
    $resp = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);

    return [
        'http_code' => (int)($info['http_code'] ?? 0),
        'body'      => is_string($resp) ? $resp : '',
        'errno'     => $errno,
        'error'     => $error,
        'headers'   => $headers,
        'primary_ip' => (string)($info['primary_ip'] ?? ''),
        'total_time' => round((float)($info['total_time'] ?? 0), 3),
    ];
}

// ---------------------------------------------------------------------------
// 官方 SDK 等价实现：加签原文 = pop_empty_value + sort_dict + 紧凑 JSON
// ---------------------------------------------------------------------------
function filterEmpty(array $params): array
{
    $r = [];
    foreach ($params as $k => $v) {
        if ($v === null || $v === '' || $v === []) {
            continue;
        }
        $r[$k] = $v;
    }
    return $r;
}

function signContent(array $data): string
{
    $params = filterEmpty($data);
    ksort($params);
    return (string)json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * 归一化密钥文本（与 HuifuService::normalizePem 保持一致）
 */
function normalizePem(string $key): string
{
    $key = str_replace(['\\n', '\\r'], ["\n", ''], $key);
    $key = (string)preg_replace('/^\xEF\xBB\xBF/', '', $key);
    return trim($key);
}

/**
 * 生成候选 PEM（与 HuifuService::pemCandidates 保持一致）
 * 兼容：标准多行 PEM、单行粘连 PEM、无标记裸 Base64（PKCS#8 / PKCS#1）
 */
function pemCandidates(string $key, string $kind): array
{
    $candidates = [$key];
    $body = preg_replace('/\s+/', '', (string)preg_replace('/-----[^-]+-----/', '', $key));
    if ($body !== '') {
        $chunked = chunk_split($body, 64, "\n");
        if ($kind === 'PRIVATE') {
            $candidates[] = "-----BEGIN PRIVATE KEY-----\n{$chunked}-----END PRIVATE KEY-----\n";
            $candidates[] = "-----BEGIN RSA PRIVATE KEY-----\n{$chunked}-----END RSA PRIVATE KEY-----\n";
        } else {
            $candidates[] = "-----BEGIN PUBLIC KEY-----\n{$chunked}-----END PUBLIC KEY-----\n";
            $candidates[] = "-----BEGIN RSA PUBLIC KEY-----\n{$chunked}-----END RSA PUBLIC KEY-----\n";
        }
    }
    return array_values(array_unique($candidates));
}

function opensslErrorLast(): string
{
    $error = '';
    while (($msg = openssl_error_string()) !== false) {
        $error = (string)$msg;
    }
    return $error;
}

/**
 * 输出密钥摘要（不泄露完整内容）
 */
function maskKey(string $key): string
{
    $len = strlen($key);
    if ($len <= 60) {
        return '[长度 ' . $len . '] ' . $key;
    }
    return '[长度 ' . $len . '] ' . substr($key, 0, 24) . ' ...... ' . substr($key, -24);
}

// ---------------------------------------------------------------------------
// 模式二：真实签名下单
// ---------------------------------------------------------------------------
$keyArg = opt('private-key');
if ($keyArg !== null) {
    section('模式二：真实签名下单探测');

    $sysId = (string)opt('sys-id', '');
    $productId = (string)opt('product-id', '');
    $huifuId = (string)opt('huifu-id', '');
    $tradeType = (string)opt('trade-type', 'T_APP');
    $amount = (string)opt('amount', '0.01');

    $missing = [];
    foreach (['sys-id' => $sysId, 'product-id' => $productId, 'huifu-id' => $huifuId] as $k => $v) {
        if ($v === '') {
            $missing[] = '--' . $k;
        }
    }

    // 读取私钥（文件或内联内容），并输出摘要便于核对
    if (is_file($keyArg)) {
        $keyRaw = (string)file_get_contents($keyArg);
        line('  私钥来源   : 文件 ' . $keyArg);
    } elseif (preg_match('#^(/|\./|\.\./|[A-Za-z]:[\\\\/])#', $keyArg) === 1) {
        line('  ⚠ 传入的是文件路径但文件不存在：' . $keyArg);
        line('    请先创建并写入私钥，例如：');
        line('      vi ' . $keyArg . '     # 粘贴私钥内容后保存（:wq）');
        exit(3);
    } else {
        $keyRaw = $keyArg;
        line('  私钥来源   : 命令行内联内容');
    }

    $keyRaw = normalizePem($keyRaw);
    line('  内容摘要   : ' . maskKey($keyRaw));
    line('  含 PEM 标记: ' . (strpos($keyRaw, '-----BEGIN') !== false ? '是' : '否'));
    if (preg_match('/-----BEGIN ([^-]+)-----/', $keyRaw, $mk)) {
        line('  标记类型   : ' . trim($mk[1]));
    }
    line('  是否加密   : ' . (stripos($keyRaw, 'ENCRYPTED') !== false ? '是（不支持，需提供未加密私钥）' : '否'));

    $candidates = pemCandidates($keyRaw, 'PRIVATE');
    $priv = false;
    $hitIndex = 0;
    foreach ($candidates as $i => $pem) {
        $res = openssl_pkey_get_private($pem);
        if ($res !== false) {
            $priv = $res;
            $hitIndex = $i + 1;
            break;
        }
    }
    if ($priv === false) {
        line('  私钥解析失败 —— 常见原因：');
        line('    ① 传入的不是私钥（例如误把「商户公钥」「汇付公钥」当私钥）；');
        line('    ② 内容被截断（2048 位私钥的 Base64 体通常在 1600 字符以上）；');
        line('    ③ 使用了加密私钥或国密 SM2 私钥。');
        $err = opensslErrorLast();
        if ($err !== '') {
            line('    OpenSSL  : ' . $err);
        }
        exit(3);
    }
    line(sprintf('  解析方式   : 候选 %d/%d 命中', $hitIndex, count($candidates)));

    if ($missing !== []) {
        line('  缺少参数：' . implode(' ', $missing));
        exit(3);
    }

    // 1) 由私钥推导商户公钥（用于与控台逐字对比）
    $details = openssl_pkey_get_details($priv);
    $pubPem = (string)($details['key'] ?? '');
    $pubSingle = preg_replace('/-----[^-]+-----|\s+/', '', $pubPem);
    section('1) 由私钥推导出的商户公钥（请与汇付控台登记的商户公钥逐字对比）');
    line('  单行 Base64:');
    line('    ' . $pubSingle);
    line();
    line('  完整 PEM:');
    line($pubPem);
    line('  提示：控台商户公钥若与上面不一致 → 当前私钥不是该系统的配对私钥，必然 922 签名错误。');

    // 2) 组装并签名（严格按官方算法）
    $reqSeqId = 'PROBE' . date('YmdHis') . random_int(1000, 9999);
    $data = [
        'req_date'   => date('Ymd'),
        'req_seq_id' => $reqSeqId,
        'huifu_id'   => $huifuId,
        'trade_type' => $tradeType,
        'trans_amt'  => number_format((float)$amount, 2, '.', ''),
        'goods_desc' => '连通性诊断',
    ];

    $plain = signContent($data);
    $sig = '';
    $ok = openssl_sign($plain, $sig, $priv, OPENSSL_ALGO_SHA256);
    if (!$ok) {
        line('  签名失败：私钥不可用于 SHA256withRSA');
        exit(3);
    }

    section('2) 签名原文与报文');
    line('  待签名原文:');
    line('    ' . $plain);

    $envelope = json_encode([
        'sys_id'     => $sysId,
        'product_id' => $productId,
        'sign'       => base64_encode($sig),
        'data'       => $data,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    line();
    line('  请求报文:');
    line('    ' . $envelope);

    $res = postJson(GATEWAY . JSPAY_PATH, $envelope);

    section('3) 网关响应');
    line(sprintf('  HTTP 状态码 : %d', $res['http_code']));
    line(sprintf('  curl errno  : %d%s', $res['errno'], $res['errno'] ? ' (' . $res['error'] . ')' : ''));
    line(sprintf('  远端 IP     : %s', $res['primary_ip']));
    line(sprintf('  耗时        : %.3fs', $res['total_time']));
    line('  响应头      :');
    foreach ($res['headers'] as $h) {
        line('    ' . $h);
    }
    line(sprintf('  响应体(%d字节): %s', strlen($res['body']), $res['body'] === '' ? '(空)' : $res['body']));

    section('判读');
    if ($res['http_code'] === 922) {
        line('  → 922 = 网关签名校验失败（业务处理前拒绝）。当前签名算法已与官方 SDK 完全一致，');
        line('    请重点核对：');
        line('      ① 上面推导出的商户公钥是否与「汇付控台 → 开发设置 → 密钥管理」登记的商户公钥一致；');
        line('      ② sys_id / product_id / huifu_id 三者是否属于同一商户主体且已开通交易产品；');
        line('      ③ 若控台公钥与推导值不一致：在控台重新生成密钥对并下载私钥，或上传当前公钥后再试。');
    } elseif ($res['http_code'] === 0) {
        line('  → 网络不可达，先排查服务器出网与 DNS。');
    } elseif ($res['body'] !== '' && (str_starts_with(ltrim($res['body']), '{') || str_starts_with(ltrim($res['body']), '['))) {
        line('  → 网关已放行并返回业务报文，签名通过。后续按 resp_code / resp_desc 处理业务问题。');
    } else {
        line('  → 非预期响应，请结合上面的状态码与响应头判断。');
    }
    exit(0);
}

// ---------------------------------------------------------------------------
// 模式一：连通性与报文格式探测
// ---------------------------------------------------------------------------
section('环境信息');
line('PHP 版本    : ' . PHP_VERSION);
$curlVer = curl_version();
line('cURL 版本   : ' . ($curlVer['version'] ?? ''));
line('cURL SSL    : ' . ($curlVer['ssl_version'] ?? ''));
line('网关地址    : ' . GATEWAY);

section('0) 出口 IP（用于核对汇付白名单，取到即需加入白名单）');
foreach (['https://myip.ipip.net', 'https://api.ipify.org', 'https://ifconfig.me/ip'] as $echo) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $echo);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $ip = curl_exec($ch);
    $code = (int)(curl_getinfo($ch, CURLINFO_HTTP_CODE) ?: 0);
    curl_close($ch);
    if (is_string($ip) && $ip !== '' && $code === 200) {
        line("  出口 IP（{$echo}）: " . trim($ip));
        break;
    }
    line("  出口 IP（{$echo}）: 获取失败（HTTP {$code}）");
}

section('1) 连通性探测');
$conn = postJson(GATEWAY . JSPAY_PATH, '{}');
line(sprintf('  POST %s → HTTP %d%s', JSPAY_PATH, $conn['http_code'], $conn['errno'] ? ' errno=' . $conn['errno'] : ''));
if ($conn['errno'] !== 0 || $conn['http_code'] === 0) {
    line();
    line('  结论：网关不可达 → 排查服务器出网（安全组/防火墙/DNS/代理）。');
    exit(2);
}
line('  网关可达。注意：未签名请求返回 922 属预期（922 = 签名错误）。');

section('下一步');
line('  配置密钥后可做「真实签名下单」探测，定位是否为密钥配对问题：');
line('    php tests/huifu_api_probe.php --private-key=私钥文件路径 \\');
line('        --sys-id=xxx --product-id=xxx --huifu-id=xxx');
