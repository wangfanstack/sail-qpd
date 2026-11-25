<?php
/**
 * 微信支付 V3 配置构建器 —— 单元测试
 * ---------------------------------------------------------------------------
 * 目标：验证 WechatPayV3Config 的正确性，覆盖以下场景：
 *   1. build() — 从V2配置数组构建V3配置（正常路径）
 *   2. build() — 缺少必填字段时应抛异常
 *   3. isV3Mode() — V2/V3 开关逻辑（0/1/空）
 *   4. validate() — 配置完整性校验
 *   5. resolvePrivateKey — 私钥从数据库字符串加载
 *   6. resolvePrivateKey — 私钥从文件降级加载
 *
 * 退出码：0 = 全部通过，1 = 存在失败用例
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use app\common\service\weChat\WechatPayV3Config;

$passed = 0;
$failed = 0;
$errors = [];

function assert_equal(string $label, $expected, $actual): void
{
    global $passed, $failed, $errors;
    if ($expected === $actual) {
        $passed++;
        echo "  ✓ {$label}" . PHP_EOL;
    } else {
        $failed++;
        $msg = "✗ {$label}\n    expected: " . var_export($expected, true) . "\n    actual:   " . var_export($actual, true);
        $errors[] = $msg;
        echo "  {$msg}" . PHP_EOL;
    }
}

function assert_contains(string $label, string $needle, string $haystack): void
{
    global $passed, $failed, $errors;
    if (strpos($haystack, $needle) !== false) {
        $passed++;
        echo "  ✓ {$label}" . PHP_EOL;
    } else {
        $failed++;
        $msg = "✗ {$label}\n    字符串不包含: '{$needle}'";
        $errors[] = $msg;
        echo "  {$msg}" . PHP_EOL;
    }
}

function assert_throw(string $label, callable $fn, string $expectedExceptionClass = \RuntimeException::class): void
{
    global $passed, $failed, $errors;
    try {
        $fn();
        $failed++;
        $msg = "✗ {$label}\n    期望抛出 {$expectedExceptionClass}，但未抛出异常";
        $errors[] = $msg;
        echo "  {$msg}" . PHP_EOL;
    } catch (\Throwable $e) {
        if ($e instanceof $expectedExceptionClass) {
            $passed++;
            echo "  ✓ {$label} (抛出: {$e->getMessage()})" . PHP_EOL;
        } else {
            $failed++;
            $msg = "✗ {$label}\n    期望 {$expectedExceptionClass}，实际: " . get_class($e);
            $errors[] = $msg;
            echo "  {$msg}" . PHP_EOL;
        }
    }
}

// ============================================================
//  测试数据
// ============================================================

$validV2Config = [
    'wechatPay_appId'      => 'wx1234567890abcdef',
    'wechatPay_mchId'      => '1900000100',
    'wechatPay_key'        => 'abcdefghijklmn1234567890abcdef', // V2 MD5 key（保留）
    'wechatPay_apiV3Key'   => 'v3SecretKey1234567890abcdef1234',
    'wechatPay_mchSerialNo'=> '6BA9D6B5A6B728A3C4E5C2C59E8967890D91E8A9',
    'wechatPay_privateKey' => "-----BEGIN PRIVATE KEY-----\nMIIEvgIBADANBgkqhkiG9w0BAQEFAASCBKgwggSkAgEAAoIBAQC0\n-----END PRIVATE KEY-----",
    'wechatPay_notifyUrlV3'=> 'https://example.com/api/pay/notify/wechat-v3',
    'wechatPay_useV3'      => '1',
];

echo PHP_EOL . "========================================" . PHP_EOL;
echo "  微信支付 V3 配置构建器 单元测试" . PHP_EOL;
echo "========================================" . PHP_EOL . PHP_EOL;

// ============================================================
//  1. build() 正常路径
// ============================================================
echo "1. build() — 正常构建 V3 配置" . PHP_EOL;

$config = WechatPayV3Config::build($validV2Config);
assert_equal('mchid=1900000100', '1900000100', $config['mchid']);
assert_equal('appid=wx1234567890abcdef', 'wx1234567890abcdef', $config['appid']);
assert_equal('apiV3Key', 'v3SecretKey1234567890abcdef1234', $config['apiV3Key']);
assert_equal('merchantSerialNumber', '6BA9D6B5A6B728A3C4E5C2C59E8967890D91E8A9', $config['merchantSerialNumber']);
assert_contains('privateKey包含BEGIN', '-----BEGIN PRIVATE KEY-----', $config['merchantPrivateKey']);
assert_contains('privateKey包含END', '-----END PRIVATE KEY-----', $config['merchantPrivateKey']);
assert_equal('notifyUrl', 'https://example.com/api/pay/notify/wechat-v3', $config['notifyUrl']);
assert_equal('useV3=1', 1, $config['useV3']);

// ============================================================
//  2. build() — useV3=0
// ============================================================
echo PHP_EOL . "2. build() — V2 模式（useV3=0）" . PHP_EOL;

$v2ModeConfig = $validV2Config;
$v2ModeConfig['wechatPay_useV3'] = '0';
$configV2 = WechatPayV3Config::build($v2ModeConfig);
assert_equal('useV3=0', 0, $configV2['useV3']);

// ============================================================
//  3. isV3Mode() 各种边界值
// ============================================================
echo PHP_EOL . "3. isV3Mode() — 开关逻辑" . PHP_EOL;

assert_equal('useV3=1 → true', true, WechatPayV3Config::isV3Mode(['wechatPay_useV3' => '1']));
assert_equal('useV3=0 → false', false, WechatPayV3Config::isV3Mode(['wechatPay_useV3' => '0']));
assert_equal('useV3=空 → false', false, WechatPayV3Config::isV3Mode(['wechatPay_useV3' => '']));
assert_equal('useV3=不存在的key → false', false, WechatPayV3Config::isV3Mode([]));
assert_equal('useV3=字符串"on" → false', false, WechatPayV3Config::isV3Mode(['wechatPay_useV3' => 'on']));

// ============================================================
//  4. validate() 配置完整性检查
// ============================================================
echo PHP_EOL . "4. validate() — 配置完整性校验" . PHP_EOL;

$validResult = WechatPayV3Config::validate(WechatPayV3Config::build($validV2Config));
assert_equal('完整配置 → valid=true', true, $validResult['valid']);
assert_equal('完整配置 → missing为空', [], $validResult['missing']);

$incompleteConfig = WechatPayV3Config::build([
    'wechatPay_appId'      => 'wx1234567890abcdef',
    'wechatPay_mchId'      => '1900000100',
    'wechatPay_apiV3Key'   => '', // 缺失
    'wechatPay_mchSerialNo'=> '',
    'wechatPay_privateKey' => "-----BEGIN PRIVATE KEY-----\nkey\n-----END PRIVATE KEY-----",
]);
$invalidResult = WechatPayV3Config::validate($incompleteConfig);
assert_equal('不完整配置 → valid=false', false, $invalidResult['valid']);
assert_equal('不完整配置 → missing非空', false, empty($invalidResult['missing']));
echo "  ℹ 缺失字段: " . implode(', ', $invalidResult['missing']) . PHP_EOL;

// ============================================================
//  5. 私钥重新格式化（无 BEGIN/END 标记时自动补全）
// ============================================================
echo PHP_EOL . "5. 私钥格式化 — 无 BEGIN/END 时自动补全" . PHP_EOL;

$rawKeyConfig = $validV2Config;
$rawKeyConfig['wechatPay_privateKey'] = 'MIIEvgIBADANBgkqhkiG9w0BAQEFAASCBKgwggSkAgEAAoIBAQC0';
$formatted = WechatPayV3Config::build($rawKeyConfig);
assert_contains('自动补全私钥BEGIN', '-----BEGIN PRIVATE KEY-----', $formatted['merchantPrivateKey']);
assert_contains('自动补全私钥END', '-----END PRIVATE KEY-----', $formatted['merchantPrivateKey']);

// ============================================================
//  6. 私钥降级：从 V2 keyPath 文件读取
// ============================================================
echo PHP_EOL . "6. 私钥降级 — 从 V2 keyPath 文件读取" . PHP_EOL;

// 创建一个临时 PEM 文件用于测试
$tmpKeyPath = sys_get_temp_dir() . '/test_wechat_key_' . uniqid() . '.pem';
file_put_contents($tmpKeyPath, "-----BEGIN PRIVATE KEY-----\nTestKeyContent\n-----END PRIVATE KEY-----");

$fileKeyConfig = $validV2Config;
unset($fileKeyConfig['wechatPay_privateKey']); // V3 私钥为空
$fileKeyConfig['wechatPay_keyPath'] = $tmpKeyPath;

$fileBuilt = WechatPayV3Config::build($fileKeyConfig);
assert_contains('从文件降级加载私钥', '-----BEGIN PRIVATE KEY-----', $fileBuilt['merchantPrivateKey']);

unlink($tmpKeyPath); // 清理
echo "  ℹ 已清理临时文件" . PHP_EOL;

// ============================================================
//  7. 无可用私钥 → 抛异常
// ============================================================
echo PHP_EOL . "7. 无可用私钥 → 应抛 RuntimeException" . PHP_EOL;

$noKeyConfig = $validV2Config;
unset($noKeyConfig['wechatPay_privateKey'], $noKeyConfig['wechatPay_keyPath']);
$noKeyConfig['wechatPay_keypath'] = '/nonexistent/file.pem';

assert_throw('无可用私钥时抛异常', function () use ($noKeyConfig) {
    WechatPayV3Config::build($noKeyConfig);
}, \RuntimeException::class);

// ============================================================
//  测试结果
// ============================================================
echo PHP_EOL . "========================================" . PHP_EOL;
echo "  测试结果: {$passed} 通过, {$failed} 失败" . PHP_EOL;
echo "========================================" . PHP_EOL;

if ($failed > 0) {
    echo PHP_EOL . "失败详情:" . PHP_EOL;
    foreach ($errors as $err) {
        echo $err . PHP_EOL . PHP_EOL;
    }
    exit(1);
}

echo "✓ 全部测试通过！" . PHP_EOL;
exit(0);
