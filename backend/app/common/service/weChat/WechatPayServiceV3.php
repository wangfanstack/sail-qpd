<?php

namespace app\common\service\weChat;

use app\common\exceptions\AppException;
use app\common\exceptions\LockException;
use app\common\exceptions\PayException;
use app\common\lock\PayBusinessLock;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PayService;
use support\Cache;
use support\Container;
use support\Log;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use WeChatPay\Builder;
use WeChatPay\Formatter;
use WeChatPay\Crypto\Rsa;
use WeChatPay\Crypto\AesGcm;
use WeChatPay\Util\PemUtil;

/**
 * 微信支付 V3 服务
 * 
 * V2→V3 API 映射关系：
 *   V2: /pay/unifiedorder (XML)           → V3: /v3/pay/transactions/jsapi|app|h5|native (JSON)
 *   V2: /pay/orderquery (XML)             → V3: /v3/pay/transactions/out-trade-no/{out_trade_no} (GET)
 *   V2: /pay/closeorder (XML)             → V3: /v3/pay/transactions/out-trade-no/{out_trade_no}/close (POST)
 *   V2: /secapi/pay/refund (XML+双向证书)  → V3: /v3/refund/domestic/refunds (JSON+RSA)
 * 
 * 签名变更：MD5(APIv2 Key) → RSA256(商户私钥)
 * 回调验签：MD5 + XML → Wechatpay-Signature 头验证 + AES-GCM 解密
 */
class WechatPayServiceV3
{
    /**
     * SDK 客户端实例（单例）
     */
    private $client = null;

    /**
     * V3 配置数组
     */
    private array $config = [];

    /**
     * 平台证书列表 [$serialNo => 平台证书(PEM)]
     * 由 initClient 下载并缓存，供回调验签时按 serial 选取
     */
    private array $platformCerts = [];

    /**
     * 构造函数：从 sysConfig('wechatPay') 构建 V3 配置
     */
    public function __construct()
    {
        $v2Config = sysConfig('wechatPay');
        if (empty($v2Config)) {
            throw new PayException('微信支付配置缺失：sysConfig(wechatPay) 返回空');
        }

        $this->config = WechatPayV3Config::build($v2Config);

        // 校验 V3 配置完整性
        $validation = WechatPayV3Config::validate($this->config);
        if (!$validation['valid']) {
            throw new PayException('微信支付V3配置不完整，缺少：' . implode(', ', $validation['missing']));
        }

        // 初始化 SDK 客户端
        $this->initClient();
    }

    /**
     * 初始化 V3 SDK 客户端
     */
    protected function initClient(): void
    {
        try {
            // 加载商户私钥（PEM 格式）
            
            $privateKey = Rsa::from($this->config['merchantPrivateKey']);
            

            // 平台证书：从微信下载并解密（带缓存），用于回调验签与请求加密
            $certs = $this->loadPlatformCerts($privateKey);
            $this->platformCerts = $certs;

            // 构建 Builder。certs 为必填项（[$serial => 平台证书] 对）。
            $this->client = Builder::factory([
                'mchid'      => $this->config['mchid'],
                'serial'     => $this->config['merchantSerialNumber'],
                'privateKey' => $privateKey,
                'certs'      => $certs,
                'secret'     => $this->config['apiV3Key'],
            ]);

            Log::info('WechatPayServiceV3 SDK 初始化成功', [
                'mchid'  => $this->config['mchid'],
                'serial' => $this->config['merchantSerialNumber'],
                'cert_count' => count($certs),
            ]);
        } catch (\Throwable $e) {
            Log::error('V3 SDK 客户端初始化失败', [
                'error' => $e->getMessage(),
                'mchid' => $this->config['mchid'],
            ]);
            throw new PayException('微信支付V3初始化失败：' . $e->getMessage());
        }
    }

    /**
     * 下载平台证书（用于回调验签）。
     *
     * 微信 V3 平台证书会定期轮换，需从 /v3/certificates 接口获取并经 APIv3 密钥解密。
     * 结果缓存到 Redis（默认 1 天），避免每次请求都下载。
     *
     * @param \OpenSSLAsymmetricKey|string $privateKey 商户私钥
     * @return array<string, mixed>  [$serialNo => 平台证书(PEM/资源)]
     */
    private function loadPlatformCerts($privateKey): array
    {
        $cacheKey = 'wechatpay_v3_platform_certs_' . ($this->config['mchid'] ?? '');
        $cached = Cache::get($cacheKey);
        if (!empty($cached) && is_array($cached)) {
            return $cached;
        }

        // 注意：本 SDK 版本的 Builder::factory 强制要求 certs 必填，因此无法用它创建
        // 「无 certs 的临时 client」去下载平台证书（会陷入鸡生蛋问题）。
        // 这里改用 Guzzle 直接请求 /v3/certificates 接口，手工用商户私钥签名 Authorization 头。
        $uri = 'https://api.mch.weixin.qq.com/v3/certificates';
        $method = 'GET';
        $timestamp = (string) Formatter::timestamp();
        $nonce = Formatter::nonce();
        $message = Formatter::request($method, '/v3/certificates', $timestamp, $nonce, '');
        $signature = Rsa::sign($message, $privateKey);
        $authorization = Formatter::authorization(
            $this->config['mchid'],
            $nonce,
            $signature,
            $timestamp,
            $this->config['merchantSerialNumber']
        );

        try {
            $client = new \GuzzleHttp\Client();
            $resp = $client->request($method, $uri, [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Authorization' => $authorization,
                    'User-Agent'    => 'wechatpay-php/mall',
                ],
                'http_errors' => false,
            ]);
            $status = $resp->getStatusCode();
            $body = (string) $resp->getBody();
            if ($status < 200 || $status >= 300) {
                throw new \RuntimeException("HTTP {$status}: {$body}");
            }
            $data = json_decode($body, true) ?? [];
        } catch (\Throwable $e) {
            throw new PayException('下载微信平台证书失败：' . $e->getMessage());
        }

        $certs = [];
        foreach ($data['data'] ?? [] as $item) {
            $encryptCert = $item['encrypt_certificate'] ?? [];
            $ciphertext  = $encryptCert['ciphertext'] ?? '';
            $nonce       = $encryptCert['nonce'] ?? '';
            $ad          = $encryptCert['associated_data'] ?? '';
            if (!$ciphertext || !$nonce) {
                continue;
            }
            try {
                $certPem = AesGcm::decrypt($ciphertext, $this->config['apiV3Key'], $nonce, $ad);
            } catch (\Throwable $e) {
                Log::warning('微信平台证书解密失败，已跳过', ['error' => $e->getMessage()]);
                continue;
            }
            $serial = PemUtil::parseCertificateSerialNo($certPem);
            $certs[$serial] = $certPem;
        }

        if (empty($certs)) {
            throw new PayException('微信平台证书下载后为空，请检查 APIv3 密钥与商户配置');
        }

        // 缓存 1 天（微信平台证书轮换周期长，缓存减少请求）
        Cache::set($cacheKey, $certs, 86400);

        return $certs;
    }

    /**
     * 按回调头 Wechatpay-Serial 选取对应平台证书
     * @param string $serial 微信回调头中的证书序列号
     * @return string|null 平台证书(OpenSSL X.509 资源或 PEM)，未命中返回 null
     */
    private function selectPlatformCert(string $serial)
    {
        if (empty($serial)) {
            return null;
        }

        if (isset($this->platformCerts[$serial])) {
            return $this->platformCerts[$serial];
        }

        // initClient 可能尚未执行（如直接调用 notify 场景），保险起见从缓存重新加载
        $cacheKey = 'wechatpay_v3_platform_certs_' . ($this->config['mchid'] ?? '');
        $cached = Cache::get($cacheKey);
        if (!empty($cached) && is_array($cached) && isset($cached[$serial])) {
            $this->platformCerts = $cached;
            return $cached[$serial];
        }

        return null;
    }

    // ============================================================
    //  下单 API（V3: /v3/pay/transactions/{jsapi|app|h5|native}）
    // ============================================================

    /**
     * 统一下单
     * 
     * @param string $orderSn  商户订单号
     * @param string $title    商品描述（V3 字段名：description）
     * @param string $amount   支付金额（元）
     * @param string|null $openId  JSAPI 用户的 openid
     * @return array  前端调起支付所需的配置参数
     * @throws PayException
     */
    public function create(string $orderSn, string $title, string $amount, ?string $openId = null): array
    {
        $totalFee = (int)($amount * 100); // 金额单位：分

        // 判断平台类型
        $platform = request()->platform;
        if (!is_numeric($platform)) {
            $map = ['app' => 0, 'mpapp' => 1, 'wxapp' => 2, 'h5' => 2];
            $platform = $map[$platform] ?? 1;
        }
        $platform = (int)$platform;

        // 构建 V3 通用请求体
        $body = [
            'appid'        => (string)($this->config['appid'] ?? ''),
            'mchid'        => (string)($this->config['mchid'] ?? ''),
            'description'  => mb_substr($title, 0, 127), // V3 限制127字符
            'out_trade_no' => (string)$orderSn,
            'notify_url'   => $this->getNotifyUrl(),
            'amount'       => [
                'total'    => $totalFee,
                'currency' => 'CNY',
            ],
        ];

        // 根据平台选择对应的 V3 端点
        if ($platform === 0) {
            // APP 支付
            $endpoint = 'v3/pay/transactions/app';
            $resp = $this->post($endpoint, ['json' => $body]);
            $prepayId = $resp['prepay_id'] ?? '';
            if (!$prepayId) {
                throw new PayException('V3 APP下单预支付ID缺失');
            }
            return $this->buildAppConfig($prepayId);
        }

        if ($platform === 2) {
            // H5 支付
            $body['scene_info'] = [
                'payer_client_ip' => request()->getRealIp() ?: '127.0.0.1',
                'h5_info'         => [
                    'type' => 'Wap',
                ],
            ];
            $endpoint = 'v3/pay/transactions/h5';
            $resp = $this->post($endpoint, ['json' => $body]);
            $h5Url = $resp['h5_url'] ?? '';
            if (!$h5Url) {
                throw new PayException('V3 H5下单h5_url缺失');
            }
            return ['mweb_url' => $h5Url, 'h5_url' => $h5Url, 'prepay_id' => $resp['prepay_id'] ?? ''];
        }

        // JSAPI 支付（公众号/小程序，平台=1 是默认）
        if (empty($openId)) {
            throw new PayException('V3 JSAPI下单缺少openid');
        }
        $body['payer'] = ['openid' => (string)$openId];

        $endpoint = 'v3/pay/transactions/jsapi';
        $resp = $this->post($endpoint, ['json' => $body]);
        $prepayId = $resp['prepay_id'] ?? '';
        if (!$prepayId) {
            throw new PayException('V3 JSAPI下单预支付ID缺失');
        }

        // JSAPI 返回前端调起参数（小程序/公众号同一格式）
        return $this->buildJsapiConfig($prepayId, (string)$this->config['appid']);
    }

    // ============================================================
    //  订单查询（V3: GET /v3/pay/transactions/out-trade-no/{out_trade_no}）
    // ============================================================

    /**
     * 查询订单
     * 
     * @param string $orderSn  商户订单号
     * @return array  兼容 V2 格式的订单状态数据
     * @throws PayException
     */
    public function query(string $orderSn): array
    {
        $resp = $this->get('v3/pay/transactions/out-trade-no/' . $orderSn, [
            'query' => ['mchid' => (string)($this->config['mchid'] ?? '')],
        ]);

        // V3 返回转换为 V2 兼容格式，保证 handleTradeState 正常工作
        // 404（is_not_found）表示订单不存在/已关闭，映射为 CLOSED
        $tradeState = $resp['trade_state'] ?? ($resp['is_not_found'] ? 'CLOSED' : '');

        return [
            'return_code'   => 'SUCCESS', // V2 兼容
            'result_code'   => ($tradeState === 'CLOSED') ? 'FAIL' : 'SUCCESS',
            'trade_state'   => $tradeState,
            'transaction_id' => $resp['transaction_id'] ?? '',
            'total_fee'     => ($resp['amount']['total'] ?? 0), // 分
            'out_trade_no'  => $resp['out_trade_no'] ?? $orderSn,
            'trade_type'    => $resp['trade_type'] ?? '',
            'mch_id'        => $resp['mchid'] ?? '',
        ];
    }

    // ============================================================
    //  关单（V3: POST /v3/pay/transactions/out-trade-no/{out_trade_no}/close）
    // ============================================================

    /**
     * 关闭订单
     * 
     * @param string $orderSn  商户订单号
     * @return array
     * @throws PayException
     */
    public function close(string $orderSn): array
    {
        $this->post('v3/pay/transactions/out-trade-no/' . $orderSn . '/close', [
            'json' => ['mchid' => (string)($this->config['mchid'] ?? '')],
        ]);

        return ['return_code' => 'SUCCESS'];
    }

    // ============================================================
    //  退款查询（V3: GET /v3/refund/domestic/refunds/{out_refund_no}）
    // ============================================================

    /**
     * 查询退款状态
     * 
     * V3 退款状态枚举：
     *   SUCCESS    — 退款成功
     *   CLOSED     — 退款关闭（失败）
     *   PROCESSING — 退款处理中（商户余额不足等情况）
     * 
     * @param string $outRefundNo 商户退款单号（发起退款时的 out_refund_no）
     * @return array{refund_id:string, out_refund_no:string, status:string, amount:int, success_time:string, channel:string}
     * @throws PayException
     */
    public function refundQuery(string $outRefundNo): array
    {
        $resp = $this->get('v3/refund/domestic/refunds/' . $outRefundNo);

        // 退款单不存在（如尚未发起退款或单号错误）：抛出明确异常，
        // 让上层对账接口捕获并返回可读失败原因，而非返回空白状态误判。
        if (!empty($resp['is_not_found'])) {
            throw new PayException('微信侧未找到该退款单（out_refund_no=' . $outRefundNo . '）');
        }

        return [
            'refund_id'     => $resp['refund_id'] ?? '',
            'out_refund_no' => $resp['out_refund_no'] ?? '',
            'status'        => $resp['status'] ?? '',
            'amount'        => $resp['amount']['refund'] ?? 0,
            'success_time'  => $resp['success_time'] ?? '',
            'channel'       => $resp['channel'] ?? '',
        ];
    }

    // ============================================================
    //  退款（V3: POST /v3/refund/domestic/refunds）
    // ============================================================

    /**
     * 发起退款
     * 
     * @param string $orderSn       商户原订单号
     * @param string $totalAmt      原订单金额（元）
     * @param string $refundOrderNo 商户退款单号
     * @param string $refundAmt     退款金额（元）
     * @param string|null $remark   退款原因
     * @return array  包含 refund_id 的数组
     * @throws PayException
     */
    public function refund(string $orderSn, string $totalAmt, string $refundOrderNo, string $refundAmt, ?string $remark = null): array
    {
        $total = (int)($totalAmt * 100);
        $refund = (int)($refundAmt * 100);

        $body = [
            'out_trade_no'  => (string)$orderSn,
            'out_refund_no' => (string)$refundOrderNo,
            'amount'        => [
                'refund'   => $refund,
                'total'    => $total,
                'currency' => 'CNY',
            ],
        ];

        if ($remark && trim($remark) !== '') {
            $body['reason'] = mb_substr($remark, 0, 80);
        }

        $resp = $this->post('v3/refund/domestic/refunds', ['json' => $body]);

        if (empty($resp['refund_id'])) {
            throw new PayException('V3 退款返回中 refund_id 缺失');
        }

        return ['refund_id' => $resp['refund_id']];
    }

    // ============================================================
    //  回调处理（V3: JSON POST + Wechatpay-Signature 头验证 + AES-GCM 解密）
    // ============================================================

    /**
     * 处理 V3 支付回调通知
     * 
     * V3 回调流程：
     * 1. 从 HTTP 头获取签名相关参数
     * 2. 验证 Wechatpay-Signature 签名
     * 3. AES-GCM 解密 resource.ciphertext
     * 4. 处理解密后的支付通知
     * 
     * @return string  JSON 响应体（{code: "SUCCESS"} 或 {code: "FAIL", message: "..."})
     */
    public function notify(): string
    {
        $request = request();

        // 1. 获取 HTTP 头中的签名信息
        $signature = $request->header('Wechatpay-Signature', '');
        $timestamp  = $request->header('Wechatpay-Timestamp', '');
        $nonce      = $request->header('Wechatpay-Nonce', '');
        $serial     = $request->header('Wechatpay-Serial', '');

        // 2. 获取回调请求体
        $body = $request->rawBody();

        // 3. 验证签名（防止伪造回调）
        // 注意：V3 回调签名由微信使用【平台证书公钥】签署，必须使用平台证书验签，
        // 不能用工商户私钥。按回调头 Wechatpay-Serial 选取对应平台证书。
        $cert = $this->selectPlatformCert($serial);
        if (empty($cert)) {
            Log::error('V3 回调：未找到匹配序列号的平台证书', compact('serial'));
            return $this->callbackFail('平台证书不匹配');
        }
        try {
            $message = $timestamp . "\n" . $nonce . "\n" . $body . "\n";
            $verified = Rsa::verify($message, $signature, $cert);
        } catch (\Throwable $e) {
            Log::error('V3 回调签名验证异常', [
                'error'  => $e->getMessage(),
                'serial' => $serial,
            ]);
            return $this->callbackFail('签名验证失败');
        }
        if (!$verified) {
            Log::error('V3 回调签名验证失败', compact('serial', 'timestamp', 'nonce'));
            return $this->callbackFail('签名验证失败');
        }

        // 4. 解析回调 JSON
        $notification = json_decode($body, true);
        if (!$notification || !isset($notification['resource'])) {
            Log::error('V3 回调 JSON 解析失败', ['body' => $body]);
            return $this->callbackFail('回调数据格式异常');
        }

        $resource = $notification['resource'];

        // 5. AES-GCM 解密 resource.ciphertext
        $decrypted = $this->decryptResource(
            $resource['ciphertext']      ?? '',
            $resource['associated_data'] ?? '',
            $resource['nonce']           ?? ''
        );

        if (!$decrypted) {
            Log::error('V3 回调 AES-GCM 解密失败');
            return $this->callbackFail('解密回调数据失败');
        }

        $message = json_decode($decrypted, true);
        if (!$message) {
            Log::error('V3 回调解密后 JSON 解析失败', ['decrypted' => $decrypted]);
            return $this->callbackFail('解密数据格式异常');
        }

        // 6. 按 event_type 分流处理（避免把退款通知误当作支付通知）
        $eventType = $notification['event_type'] ?? '';
        if (str_starts_with($eventType, 'REFUND.')) {
            return $this->processRefundNotification($message, $eventType);
        }

        // 默认按支付通知处理（与 V2 相同的业务逻辑）
        return $this->processPaidNotification($message);
    }

    /**
     * 处理退款通知（event_type 以 REFUND. 开头）
     *
     * 退款结果以「主动查询 + 定时对账」为准（见 ReturnService::verifyRefundStatus），
     * 此处仅做幂等确认与审计日志记录，不直接改写退款状态，避免回调被伪造/重放导致误判。
     * 微信要求收到通知后必须返回 SUCCESS，否则会持续重试。
     */
    private function processRefundNotification(array $message, string $eventType): string
    {
        $outRefundNo = $message['out_refund_no'] ?? '';
        $outTradeNo  = $message['out_trade_no'] ?? '';

        Log::info('V3 微信退款通知', [
            'event_type'     => $eventType,
            'out_refund_no'  => $outRefundNo,
            'out_trade_no'   => $outTradeNo,
            'refund_status'  => $message['refund_status'] ?? '',
        ]);

        // 幂等：始终返回成功，真正的退款状态由对账任务校正
        return $this->callbackSuccess();
    }

    /**
     * 处理支付通知的业务逻辑（与 V2 共享）
     */
    private function processPaidNotification(array $message): string
    {
        $outTradeNo = $message['out_trade_no'] ?? '';

        // 商户号一致性校验
        $configMchId = $this->config['mchid'] ?? '';
        if (!empty($configMchId) && isset($message['mchid']) && (string)$message['mchid'] !== (string)$configMchId) {
            Log::error('V3回调商户号不一致，已拒绝', [
                'out_trade_no'   => $outTradeNo,
                'notify_mch_id'  => $message['mchid'] ?? '',
                'config_mch_id'  => $configMchId,
            ]);
            return $this->callbackFail('商户号校验失败');
        }

        /** @var PayService $pay */
        $pay = Container::get(PayService::class);
        try {
            $record = $pay->getPayRecordByOutTradeNo($outTradeNo);
            if (empty($record)) {
                Log::warning('V3回调：系统查无订单信息', ['outTradeNo' => $outTradeNo]);
                return $this->callbackSuccess(); // 幂等返回成功
            }
            $business = $pay->getPayBusiness($record);
        } catch (\Exception $exception) {
            Log::error('V3回调获取支付业务失败', [
                'out_trade_no' => $outTradeNo,
                'error'        => $exception->getMessage(),
            ]);
            return $this->callbackFail('支付记录异常，请稍后重试');
        }

        if ($business->isSuccess() || $business->isCannel() || $business->isRefundCompleted()) {
            return $this->callbackSuccess(); // 已处理，幂等返回成功
        }

        $tradeState = $message['trade_state'] ?? '';

        // V3 的 trade_state === 'SUCCESS' 表示支付成功
        if ($tradeState === 'SUCCESS') {
            // 二次确认：查单
            try {
                $confirmMessage = $this->query($outTradeNo);
            } catch (\Exception $e) {
                Log::error('V3回调二次查单异常', ['out_trade_no' => $outTradeNo, 'error' => $e->getMessage()]);
                return $this->callbackFail('查单异常，请稍后重试');
            }

            $payRecord = $business->getRecord();
            $tradeState2 = $confirmMessage['trade_state'] ?? '';
            $transactionId = $confirmMessage['transaction_id'] ?? '';

            // 金额一致性复核（礼包分期取 stage_amount 本次实付金额）
            $notifyPaid = floatval(($confirmMessage['total_fee'] ?? 0) / 100);
            $orderInfo = json_decode($payRecord->order_info, true) ?: [];
            $localAmount = floatval($orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? 0);
            if ($localAmount > 0 && abs($localAmount - $notifyPaid) > 0.01) {
                Log::error('V3回调金额不一致', [
                    'out_trade_no' => $outTradeNo,
                    'notify'       => $notifyPaid,
                    'local'        => $localAmount,
                ]);
                return $this->callbackFail('支付金额校验失败');
            }

            $business->setTransactionId($transactionId);

            try {
                PayBusinessLock::business($payRecord->from_id, function () use ($tradeState2, $outTradeNo, $business) {
                    $this->handleTradeState($tradeState2, $outTradeNo, $business);
                });
            } catch (\Exception $exception) {
                if ($exception instanceof LockException) {
                    return $this->callbackFail('交易处理中，请稍后再通知');
                }
                Log::error('V3回调交易处理异常', [
                    'out_trade_no' => $outTradeNo,
                    'error'        => $exception->getMessage(),
                ]);
                return $this->callbackFail('交易处理异常，请稍后重试');
            }
        } elseif ($tradeState === 'CLOSED') {
            // V3 通知的已关闭状态（通过关单接口主动关闭或超时）
            Log::info('V3回调：订单已关闭', ['outTradeNo' => $outTradeNo]);
            try {
                $business->cancel();
            } catch (\Exception $e) {
                Log::warning('V3回调取消订单异常', ['outTradeNo' => $outTradeNo, 'error' => $e->getMessage()]);
            }
        }

        return $this->callbackSuccess();
    }

    /**
     * 同步订单状态（从查单接口同步，与 V2 共享 handleTradeState 逻辑）
     */
    public function syncOrderInfo(string $outTradeNo): bool
    {
        /** @var PayService $pay */
        $pay = Container::get(PayService::class);
        try {
            $record = $pay->getPayRecordByOutTradeNo($outTradeNo);
            if (empty($record)) {
                return false;
            }
            $business = $pay->getPayBusiness($record);
        } catch (\Exception $exception) {
            Log::error('V3同步订单：获取支付业务失败', ['error' => $exception->getMessage()]);
            return false;
        }

        $message = $this->query($outTradeNo);
        if (($message['return_code'] ?? '') === 'SUCCESS') {
            if (($message['result_code'] ?? '') === 'SUCCESS') {
                $tradeState = $message['trade_state'];
                $this->handleTradeState($tradeState, $outTradeNo, $business);
            } elseif (($message['result_code'] ?? '') === 'FAIL') {
                $business->cancel();
            }
        }
        return true;
    }

    // ============================================================
    //  内部工具方法
    // ============================================================

    /**
     * 处理交易状态（与 V2 WechatPayService 共用逻辑）
     */
    private function handleTradeState(string $tradeState, string $outTradeNo, PayBusiness $business): void
    {
        switch ($tradeState) {
            case 'SUCCESS':
                $res = $business->success();
                if ($res === false) {
                    Log::notice(sprintf('V3支付处理：success执行失败 outTradeNo:%s', $outTradeNo));
                }
                break;
            case 'REFUND':
                $res = $business->refund();
                if ($res === false) {
                    Log::notice(sprintf('V3支付处理：refund执行失败 outTradeNo:%s', $outTradeNo));
                }
                break;
            case 'NOTPAY':
                break;
            case 'CLOSED':
                $res = $business->cancel();
                if ($res === false) {
                    Log::notice(sprintf('V3支付处理：cancel执行失败 outTradeNo:%s', $outTradeNo));
                }
                break;
            case 'REVOKED':
            case 'USERPAYING':
            case 'PAYERROR':
                break;
            default:
        }
    }

    /**
     * JSAPI 前端调起签名（小程序/公众号通用）
     * 
     * V3 签名算法：
     *   sign = RSA256(appId\n + timeStamp\n + nonceStr\n + package\n)
     * 
     * @param string $prepayId
     * @param string $appId
     * @return array
     */
    private function buildJsapiConfig(string $prepayId, string $appId): array
    {
        $timeStamp = (string)time();
        $nonceStr  = Formatter::nonce(32);
        $package   = 'prepay_id=' . $prepayId;

        // 拼接待签名字符串
        $signStr = implode("\n", [$appId, $timeStamp, $nonceStr, $package]);

        // RSA256 签名
        $paySign = Rsa::sign($signStr, $this->config['merchantPrivateKey']);

        return [
            'appId'     => $appId,
            'timeStamp' => $timeStamp,
            'nonceStr'  => $nonceStr,
            'package'   => $package,
            'signType'  => 'RSA',
            'paySign'   => $paySign,
        ];
    }

    /**
     * APP 前端调起签名
     * 
     * V3 签名算法：
     *   sign = RSA256(appid\n + timestamp\n + noncestr\n + prepayid\n)
     */
    private function buildAppConfig(string $prepayId): array
    {
        $appId     = (string)($this->config['appid'] ?? '');
        $partnerId = (string)($this->config['mchid'] ?? '');
        $timeStamp = (string)time();
        $nonceStr  = Formatter::nonce(32);
        $package   = 'Sign=WXPay';

        $signStr = implode("\n", [$appId, $timeStamp, $nonceStr, $prepayId]);

        $sign = Rsa::sign($signStr, $this->config['merchantPrivateKey']);

        return [
            'appid'     => $appId,
            'partnerid' => $partnerId,
            'prepayid'  => $prepayId,
            'package'   => $package,
            'noncestr'  => $nonceStr,
            'timestamp' => $timeStamp,
            'sign'      => $sign,
        ];
    }

    /**
     * AES-GCM 解密回调资源
     */
    private function decryptResource(string $ciphertext, string $associatedData, string $nonce): ?string
    {
        if (empty($ciphertext) || empty($nonce)) {
            return null;
        }

        try {
            $apiV3Key = $this->config['apiV3Key'] ?? '';
            $decrypted = AesGcm::decrypt($ciphertext, $apiV3Key, $nonce, $associatedData);
            return $decrypted;
        } catch (\Throwable $e) {
            Log::error('V3回调AES-GCM解密异常', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * 回调成功响应（V3 JSON格式）
     */
    private function callbackSuccess(): string
    {
        return json_encode(['code' => 'SUCCESS'], JSON_UNESCAPED_UNICODE);
    }

    /**
     * 回调失败响应（V3 JSON格式）
     */
    private function callbackFail(string $message = ''): string
    {
        $data = ['code' => 'FAIL'];
        if ($message) {
            $data['message'] = $message;
        }
        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /**
     * 获取 V3 回调通知 URL
     */
    private function getNotifyUrl(): string
    {
        $url = $this->config['notifyUrl'] ?? '';
        if (!empty($url)) {
            return $url;
        }

        // 默认回调 URL 使用 V3 专用路径
        $domain = trim(sysConfig('basics', 'domain'), '/');
        $appAlias = config('api.app_alias', 'api');
        return $domain . '/' . $appAlias . '/pay/notify/wechat-v3';
    }

    // ============================================================
    //  HTTP 请求工具方法
    // ============================================================

    /**
     * V3 POST 请求
     */
    private function post(string $endpoint, array $options): array
    {
        try {
            $resp = $this->client->chain($endpoint)->post($options);
            $statusCode = $resp->getStatusCode();
            $body = json_decode($resp->getBody()->getContents(), true) ?: [];

            if ($statusCode >= 400) {
                $errMsg = $body['message'] ?? 'V3 API 返回错误';
                Log::error('V3 POST 请求失败', [
                    'endpoint'   => $endpoint,
                    'status'     => $statusCode,
                    'response'   => $body,
                ]);
                throw new PayException('微信支付V3错误(' . $statusCode . ')：' . $errMsg);
            }

            Log::info('V3 POST 请求成功', [
                'endpoint'      => $endpoint,
                'out_trade_no'  => $body['out_trade_no'] ?? $body['prepay_id'] ?? '',
            ]);

            return $body;
        } catch (PayException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('V3 POST 请求异常', ['endpoint' => $endpoint, 'error' => $e->getMessage()]);
            throw new PayException('微信支付V3请求异常：' . $e->getMessage());
        }
    }

    /**
     * V3 GET 请求
     */
    private function get(string $endpoint, array $options = []): array
    {
        try {
            $resp = $this->client->chain($endpoint)->get($options);
            $statusCode = $resp->getStatusCode();
            $body = json_decode($resp->getBody()->getContents(), true) ?: [];

            // 404 在订单查询与退款查询中语义不同：
            // - 订单查询 404 表示该订单不存在/已关闭；
            // - 退款查询 404 表示该退款单不存在（尚未发起退款或单号错误）。
            // 统一返回 is_not_found 标记，交由调用方（query/refundQuery）各自解释，
            // 避免退款查询被错误映射为订单 CLOSED 状态。
            if ($statusCode === 404) {
                Log::info('V3 GET 查询：资源不存在（404）', ['endpoint' => $endpoint]);
                return [
                    'return_code' => 'SUCCESS',
                    'result_code' => 'FAIL',
                    'is_not_found' => true,
                ];
            }

            if ($statusCode >= 400) {
                $errMsg = $body['message'] ?? 'V3 API 返回错误';
                Log::error('V3 GET 请求失败', [
                    'endpoint' => $endpoint,
                    'status'   => $statusCode,
                    'response' => $body,
                ]);
                throw new PayException('微信支付V3查询错误(' . $statusCode . ')：' . $errMsg);
            }

            return $body;
        } catch (PayException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('V3 GET 请求异常', ['endpoint' => $endpoint, 'error' => $e->getMessage()]);
            throw new PayException('微信支付V3查询异常：' . $e->getMessage());
        }
    }
}
