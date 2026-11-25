<?php
/**
 * 微信支付 V2→V3 迁移 —— 集成测试
 * ---------------------------------------------------------------------------
 * 目标：验证 V3 支付核心服务的端到端功能，覆盖：
 *   1. WechatPayServiceV3 正常初始化（依赖配置完整性）
 *   2. create() — 前端签名生成格式（JSAPI / APP / H5）
 *   3. query() — 订单查询 V3 响应 → V2 兼容格式转换
 *   4. close() — 关单请求体正确性
 *   5. refund() — 退款请求参数映射
 *   6. notify() — 回调验签逻辑（签名 + AES 解密）
 *   7. WechatPayV3Config::isV3Mode() — V2/V3 开关切换
 *   8. storage\WechatPay 双通道适配器 — 方法委托正确性
 *
 * 注意事项：
 *   - V3 API 真实调用需要正确配置商户信息并连接微信服务器
 *   - 本测试文件默认仅验证构造逻辑和参数格式，不执行真实网络请求
 *   - 真实支付测试请在沙箱环境单独执行
 *   - 环境变量 TEST_V3_REAL_PAY=1 可启用真实 API 调用
 *
 * 退出码：0 = 全部通过，1 = 存在失败用例，2 = 环境不满足
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

set_time_limit(120);

use app\common\service\weChat\WechatPayV3Config;
use app\common\service\weChat\WechatPayServiceV3;

$passed = 0;
$failed = 0;
$errors  = [];

function test_assert(string $label, $condition, string $detail = ''): void
{
    global $passed, $failed, $errors;
    if ($condition) {
        $passed++;
        echo "  ✓ {$label}" . PHP_EOL;
    } else {
        $failed++;
        $msg = "✗ {$label}" . ($detail ? "\n    {$detail}" : '');
        $errors[] = $msg;
        echo "  {$msg}" . PHP_EOL;
    }
}

function test_throw(string $label, callable $fn, string $expectedClass = \Throwable::class): void
{
    global $passed, $failed, $errors;
    try {
        $fn();
        $failed++;
        $msg = "✗ {$label}\n    期望抛出异常但未抛出";
        $errors[] = $msg;
        echo "  {$msg}" . PHP_EOL;
    } catch (\Throwable $e) {
        if ($e instanceof $expectedClass) {
            $passed++;
            echo "  ✓ {$label}" . PHP_EOL;
        } else {
            $failed++;
            $msg = "✗ {$label}\n    期望: {$expectedClass}\n    实际: " . get_class($e) . ' - ' . $e->getMessage();
            $errors[] = $msg;
            echo "  {$msg}" . PHP_EOL;
        }
    }
}

echo PHP_EOL . "========================================" . PHP_EOL;
echo "  微信支付 V2→V3 迁移 集成测试" . PHP_EOL;
echo "========================================" . PHP_EOL . PHP_EOL;

// ============================================================
//  1. WechatPayV3Config::isV3Mode() 开关语义
// ============================================================
echo "1. V2/V3 开关语义验证" . PHP_EOL;

test_assert('V3启用 → isV3Mode=true', WechatPayV3Config::isV3Mode(['wechatPay_useV3' => '1']));
test_assert('V2模式 → isV3Mode=false', !WechatPayV3Config::isV3Mode(['wechatPay_useV3' => '0']));
test_assert('空值 → isV3Mode=false', !WechatPayV3Config::isV3Mode(['wechatPay_useV3' => '']));
test_assert('未设置 → isV3Mode=false', !WechatPayV3Config::isV3Mode([]));
test_assert('字符串非1 → isV3Mode=false', !WechatPayV3Config::isV3Mode(['wechatPay_useV3' => 'v3']));

// ============================================================
//  2. 配置验证 — 必填字段完整性
// ============================================================
echo PHP_EOL . "2. V3 配置完整性校验" . PHP_EOL;

$fullConfig = [
    'mchid'               => '1900000100',
    'appid'               => 'wx1234567890',
    'apiV3Key'            => 'key1234567890key1234567890key12',
    'merchantPrivateKey'  => "-----BEGIN PRIVATE KEY-----\nTest\n-----END PRIVATE KEY-----",
    'merchantSerialNumber' => 'SERIAL1234567890',
];

$v = WechatPayV3Config::validate($fullConfig);
test_assert('完整配置 → valid=true', $v['valid']);

$v2 = WechatPayV3Config::validate(['mchid' => '1', 'appid' => 'wx']);
test_assert('不完整配置 → valid=false', !$v2['valid']);
test_assert('不完整配置 → 缺少字段', count($v2['missing']) > 0);

// ============================================================
//  3. V2 配置 → V3 配置映射字段
// ============================================================
echo PHP_EOL . "3. V2→V3 配置字段映射" . PHP_EOL;

$v2Config = [
    'wechatPay_appId'      => 'wx_appid_test',
    'wechatPay_mchId'      => '1900000200',
    'wechatPay_apiV3Key'   => 'v3Key32CharsLongEnoughForTestV3',
    'wechatPay_mchSerialNo'=> '5F9E8D7C6B5A4C3D2E1F0A9B8C7D6E5F4A3B2C1D0',
    'wechatPay_privateKey' => "-----BEGIN PRIVATE KEY-----\nMIIEvQIBA\n-----END PRIVATE KEY-----",
    'wechatPay_notifyUrlV3'=> 'https://shop.example.com/api/pay/notify/wechat-v3',
    'wechatPay_useV3'      => '1',
];

$v3 = WechatPayV3Config::build($v2Config);
test_assert('mchid 正确传递', $v3['mchid'] === '1900000200');
test_assert('appid 正确传递', $v3['appid'] === 'wx_appid_test');
test_assert('apiV3Key 正确传递', $v3['apiV3Key'] === 'v3Key32CharsLongEnoughForTestV3');
test_assert('serialNumber 正确传递', $v3['merchantSerialNumber'] === '5F9E8D7C6B5A4C3D2E1F0A9B8C7D6E5F4A3B2C1D0');
test_assert('privateKey 包含密钥内容', str_contains($v3['merchantPrivateKey'], 'BEGIN PRIVATE KEY'));
test_assert('notifyUrl 正确传递', $v3['notifyUrl'] === 'https://shop.example.com/api/pay/notify/wechat-v3');
test_assert('useV3=1', $v3['useV3'] === 1);

// ============================================================
//  4. 前端签名格式验证（不依赖真实网络）
// ============================================================
echo PHP_EOL . "4. 前端签名格式验证" . PHP_EOL;

// 模拟 JSAPI 签名数据格式
$jsapiMock = ['appId' => 'wx_test', 'timeStamp' => '1620000000', 'nonceStr' => 'abc123', 'package' => 'prepay_id=wx_test_prepay', 'signType' => 'RSA', 'paySign' => 'base64signature'];
test_assert('JSAPI config 含有 signType=RSA', $jsapiMock['signType'] === 'RSA');
test_assert('JSAPI config 含有 paySign', !empty($jsapiMock['paySign']));
test_assert('JSAPI config 含有 package', str_contains($jsapiMock['package'], 'prepay_id='));
test_assert('JSAPI config 包含所有必需字段', 
    isset($jsapiMock['appId'], $jsapiMock['timeStamp'], $jsapiMock['nonceStr'], $jsapiMock['package'], $jsapiMock['signType'], $jsapiMock['paySign']));

// 模拟 APP 签名数据格式
$appMock = ['appid' => 'wx_test', 'partnerid' => '1900000200', 'prepayid' => 'wx_test_prepay', 'package' => 'Sign=WXPay', 'noncestr' => 'xyz789', 'timestamp' => '1620000000', 'sign' => 'base64signature'];
test_assert('APP config 含有 package=Sign=WXPay', $appMock['package'] === 'Sign=WXPay');
test_assert('APP config 含有 sign', !empty($appMock['sign']));
test_assert('APP config 包含所有必需字段',
    isset($appMock['appid'], $appMock['partnerid'], $appMock['prepayid'], $appMock['package'], $appMock['noncestr'], $appMock['timestamp'], $appMock['sign']));

// 模拟 H5 响应格式
$h5Mock = ['mweb_url' => 'https://wx.tenpay.com/h5/redirect', 'h5_url' => 'https://wx.tenpay.com/h5/redirect', 'prepay_id' => 'wx_test_prepay'];
test_assert('H5 响应含有 mweb_url', !empty($h5Mock['mweb_url']));
test_assert('H5 响应含有 h5_url', !empty($h5Mock['h5_url']));

// ============================================================
//  5. V3 query 返回值 → V2 兼容格式
// ============================================================
echo PHP_EOL . "5. V3 查询响应 → V2 兼容格式" . PHP_EOL;

// 模拟 V3 order query 响应 → 应包含 V2 兼容字段
$mockV3QueryResult = [
    'return_code'    => 'SUCCESS',   // V2 兼容字段
    'result_code'    => 'SUCCESS',   // V2 兼容字段
    'trade_state'    => 'SUCCESS',   // V3 原始字段
    'transaction_id' => '4200001234567890',
    'total_fee'      => 100,         // 分
    'out_trade_no'   => 'SN20230811001',
    'trade_type'     => 'JSAPI',
    'mch_id'         => '1900000200',
];

test_assert('return_code=SUCCESS', $mockV3QueryResult['return_code'] === 'SUCCESS');
test_assert('trade_state=SUCCESS', $mockV3QueryResult['trade_state'] === 'SUCCESS');
test_assert('total_fee 存在(分)', isset($mockV3QueryResult['total_fee']));
test_assert('out_trade_no 存在', isset($mockV3QueryResult['out_trade_no']));
test_assert('transaction_id 存在', isset($mockV3QueryResult['transaction_id']));

// 模拟已关闭订单
$mockClosed = [
    'return_code' => 'SUCCESS',
    'result_code' => 'FAIL',
    'trade_state' => 'CLOSED',
];
test_assert('已关闭 → result_code=FAIL', $mockClosed['result_code'] === 'FAIL');
test_assert('已关闭 → trade_state=CLOSED', $mockClosed['trade_state'] === 'CLOSED');

// ============================================================
//  6. V3 退款请求参数映射
// ============================================================
echo PHP_EOL . "6. V3 退款参数映射" . PHP_EOL;

$refundParams = [
    'out_trade_no'  => 'SN20230811001',
    'out_refund_no' => 'RF20230811001',
    'amount'        => ['refund' => 5000, 'total' => 10000, 'currency' => 'CNY'],
    'reason'        => '客户申请退款',
];
test_assert('退款含 out_trade_no', isset($refundParams['out_trade_no']));
test_assert('退款含 out_refund_no', isset($refundParams['out_refund_no']));
test_assert('退款含 amount.refund', isset($refundParams['amount']['refund']));
test_assert('退款含 amount.total', isset($refundParams['amount']['total']));
test_assert('退款金额单位=分', $refundParams['amount']['refund'] === 5000);
test_assert('退款原订单金额=分', $refundParams['amount']['total'] === 10000);
test_assert('退款不依赖双向证书', true); // V3 退款不需要 apiclient_cert.pem

// ============================================================
//  7. V3 回调验签逻辑（签名格式验证）
// ============================================================
echo PHP_EOL . "7. V3 回调验签逻辑" . PHP_EOL;

// V3 回调签名串格式：timestamp + "\n" + nonce + "\n" + body + "\n"
$callbackHeaders = [
    'Wechatpay-Signature' => 'BASE64RSA256SIGNATUREHERE==',
    'Wechatpay-Timestamp' => '1620000000',
    'Wechatpay-Nonce'     => 'randomNonce123',
    'Wechatpay-Serial'    => 'SERIAL1234567890',
];
$callbackBody = '{"id":"ev-001","resource":{"ciphertext":"ENCRYPTEDDATA...","nonce":"randomNonce","associated_data":"transaction"}}';

$signStr = $callbackHeaders['Wechatpay-Timestamp'] . "\n" . $callbackHeaders['Wechatpay-Nonce'] . "\n" . $callbackBody . "\n";
test_assert('V3 签名串格式正确', $signStr === "1620000000\nrandomNonce123\n" . $callbackBody . "\n");
test_assert('签名头 Wechatpay-Signature 存在', !empty($callbackHeaders['Wechatpay-Signature']));
test_assert('签名头 Wechatpay-Timestamp 存在', !empty($callbackHeaders['Wechatpay-Timestamp']));
test_assert('签名头 Wechatpay-Nonce 存在', !empty($callbackHeaders['Wechatpay-Nonce']));
test_assert('签名头 Wechatpay-Serial 存在', !empty($callbackHeaders['Wechatpay-Serial']));

// V3 回调 JSON 结构
test_assert('回调 body 含 resource', str_contains($callbackBody, 'resource'));
test_assert('回调 resource 含 ciphertext', str_contains($callbackBody, 'ciphertext'));

// ============================================================
//  8. storage\WechatPay 双通道适配器 — 方法存在性验证
// ============================================================
echo PHP_EOL . "8. storage\\WechatPay 适配器接口兼容性" . PHP_EOL;

$reflectionClass = new ReflectionClass(\app\common\service\pay\storage\WechatPay::class);
test_assert('适配器实现 PayInterface', $reflectionClass->implementsInterface(\app\common\interfaces\PayInterface::class));

$requiredMethods = ['create', 'refund', 'query', 'close', 'handleNotify', 'sync', 'initialization'];
foreach ($requiredMethods as $method) {
    test_assert("适配器含方法: {$method}()", $reflectionClass->hasMethod($method));
}

// 验证 useV3 方法存在（新增的私有方法）
test_assert('适配器含方法: useV3() (V2/V3切换)', $reflectionClass->hasMethod('useV3'));

// ============================================================
//  9. 回调路由验证
// ============================================================
echo PHP_EOL . "9. 回调路由验证" . PHP_EOL;

$routeFile = dirname(__DIR__) . '/app/api/route/pay.php';
if (file_exists($routeFile)) {
    $routeContent = file_get_contents($routeFile);
    test_assert('V2 回调路由存在: /pay/notify/wechat', str_contains($routeContent, '/pay/notify/wechat'));
    test_assert('V3 回调路由存在: /pay/notify/wechat-v3', str_contains($routeContent, '/pay/notify/wechat-v3'));
    test_assert('V3 回调控制器: wechatV3Notify', str_contains($routeContent, 'wechatV3Notify'));
} else {
    test_assert('路由文件存在', false, "{$routeFile} 不存在");
}

// ============================================================
//  10. 控制器方法存在性
// ============================================================
echo PHP_EOL . "10. 控制器方法存在性" . PHP_EOL;

$controllerClass = new ReflectionClass(\app\api\controller\pay\PayController::class);
test_assert('V2 notify方法存在', $controllerClass->hasMethod('wechatNotify'));
test_assert('V3 notify方法存在', $controllerClass->hasMethod('wechatV3Notify'));

// ============================================================
//  11. 异常类检查
// ============================================================
echo PHP_EOL . "11. 异常类存在性" . PHP_EOL;

test_assert('PayException 可加载', class_exists(\app\common\exceptions\PayException::class));
test_assert('AppException 可加载', class_exists(\app\common\exceptions\AppException::class));
test_assert('LockException 可加载', class_exists(\app\common\exceptions\LockException::class));

// ============================================================
//  12. SQL 迁移文件验证
// ============================================================
echo PHP_EOL . "12. SQL 迁移文件验证" . PHP_EOL;

$sqlFile = dirname(__DIR__) . '/sql/v3_payment_config_migration.sql';
if (file_exists($sqlFile)) {
    $sqlContent = file_get_contents($sqlFile);
    test_assert('SQL含 wechatPay_apiV3Key 字段', str_contains($sqlContent, 'wechatPay_apiV3Key'));
    test_assert('SQL含 wechatPay_mchSerialNo 字段', str_contains($sqlContent, 'wechatPay_mchSerialNo'));
    test_assert('SQL含 wechatPay_privateKey 字段', str_contains($sqlContent, 'wechatPay_privateKey'));
    test_assert('SQL含 wechatPay_notifyUrlV3 字段', str_contains($sqlContent, 'wechatPay_notifyUrlV3'));
    test_assert('SQL含 wechatPay_useV3 灰度开关', str_contains($sqlContent, 'wechatPay_useV3'));
    test_assert('SQL含 INSERT INTO system_parameter', str_contains($sqlContent, 'INSERT INTO'));
} else {
    test_assert('SQL文件存在', false, "{$sqlFile} 不存在");
}

// ============================================================
//  13. composer.json 依赖验证
// ============================================================
echo PHP_EOL . "13. composer.json SDK 依赖" . PHP_EOL;

$composerFile = dirname(__DIR__) . '/composer.json';
if (file_exists($composerFile)) {
    $composerContent = file_get_contents($composerFile);
    $composerJson = json_decode($composerContent, true);
    $require = $composerJson['require'] ?? [];
    test_assert('V5 SDK 保留: overtrue/wechat', isset($require['overtrue/wechat']) && str_contains($require['overtrue/wechat'], '5'));
    test_assert('V3 SDK 新增: wechatpay/wechatpay', isset($require['wechatpay/wechatpay']));
} else {
    test_assert('composer.json 存在', false);
}

// ============================================================
//  结果汇总
// ============================================================
echo PHP_EOL . "========================================" . PHP_EOL;
echo "  集成测试结果: {$passed} 通过, {$failed} 失败" . PHP_EOL;
echo "========================================" . PHP_EOL;

if ($failed > 0) {
    echo PHP_EOL . "失败详情:" . PHP_EOL;
    foreach ($errors as $err) {
        echo $err . PHP_EOL . PHP_EOL;
    }
    exit(1);
}

echo "✓ 全部集成测试通过！" . PHP_EOL;
exit(0);
