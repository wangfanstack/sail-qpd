<?php
/**
 * 支付宝支付服务类
 * 封装支付宝SDK核心功能
 */

namespace app\common\service\alipay;

use app\common\exceptions\LockException;
use app\common\exceptions\PayException;
use app\common\lock\PayBusinessLock;
use app\common\model\pay\PayRecord;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PayService;
use function curl_init;
use function curl_setopt;
use function curl_exec;
use function curl_errno;
use function curl_error;
use function curl_close;
use support\Container;
use support\Log;

/**
 * 支付宝支付服务
 * 
 * 功能列表：
 * - 创建支付订单
 * - 订单退款
 * - 订单查询
 * - 关闭订单
 * - 处理回调通知
 */
class AlipayService
{
    /**
     * 支付宝网关
     */
    const GATEWAY = 'https://openapi.alipay.com/gateway.do';
    
    /**
     * 沙箱网关（测试环境）
     */
    const SANDBOX_GATEWAY = 'https://openapi.alipaydev.com/gateway.do';
    
    /**
     * 配置信息
     */
    protected array $config;
    
    /**
     * 是否沙箱模式
     */
    protected bool $isSandbox = false;
    
    /**
     * 构造函数
     * 
     * @param array $config 配置信息
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->isSandbox = $config['sandbox'] ?? false;
    }
    
    /**
     * 创建支付宝订单
     * 
     * @param array $bizContent 业务参数
     * @param array $options 可选参数
     * @return array 支付结果
     * @throws PayException
     */
    public function createOrder(array $bizContent, array $options = []): array
    {
        $method = 'alipay.trade.app.pay';
        
        // 根据支付类型选择接口
        if (isset($options['qr_code']) && $options['qr_code']) {
            $method = 'alipay.trade.precreate'; // 扫码支付
        } elseif (isset($options['wap']) && $options['wap']) {
            $method = 'alipay.trade.wap.pay'; // WAP支付
        }
        
        $params = [
            'app_id' => $this->config['app_id'] ?? '',
            'method' => $method,
            'format' => 'json',
            'charset' => 'UTF-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0',
            'notify_url' => $options['notify_url'] ?? $this->config['notify_url'] ?? '',
            'biz_content' => json_encode($bizContent),
        ];
        
        if (!empty($options['return_url'])) {
            $params['return_url'] = $options['return_url'];
        }
        
        // 生成签名
        $params['sign'] = $this->generateSign($params);
        
        Log::info('Alipay创建订单', ['method' => $method, 'out_trade_no' => $bizContent['out_trade_no']]);

        // 诊断日志：打印完整请求参数，便于排查"商家订单参数异常"等错误
        Log::info('支付宝下单完整请求参数', [
            'is_sandbox'  => $this->isSandbox,
            'app_id'      => $this->config['app_id'] ?? '',
            'method'      => $method,
            'biz_content' => $bizContent,
            'all_params'  => $params,
            'order_string'=> http_build_query($params),
        ]);

        return [
            'order_string' => http_build_query($params),
            'params' => $params,
        ];
    }
    
    /**
     * 订单退款
     * 
     * @param string $outTradeNo 商户订单号
     * @param string $refundOrderNo 退款订单号
     * @param string $totalAmount 订单总金额（支付宝退款接口不使用，保留以兼容 PayInterface 调用方契约）
     * @param string $refundAmount 退款金额
     * @param string $remark 退款备注
     * @param string $tradeNo 支付宝交易号（可选，与 out_trade_no 同时传，官方样例推荐）
     * @return array 退款结果
     * @throws PayException
     */
    public function refund(string $outTradeNo, string $refundOrderNo, string $totalAmount, string $refundAmount, string $remark = '', string $tradeNo = ''): array
    {
        // 构建业务参数（对齐官方样例 alipay.trade.refund）：
        // - out_trade_no / trade_no：商户订单号与支付宝交易号（二选一即可，同时传可加速定位交易）
        // - out_request_no：退款请求号（必填，作为本地退款单号，也是后续退款查询的 out_request_no）
        // - refund_amount：退款金额（元，两位小数字符串）
        // - refund_reason：退款原因（可选，为空时不传，避免支付宝将空串判为非法参数）
        $bizContent = [
            'out_trade_no'   => $outTradeNo,
            'out_request_no' => $refundOrderNo,
            // 金额统一格式化为两位小数字符串，避免 10.1/10.10 等精度问题（与 createOrder 规范一致）
            'refund_amount'  => number_format((float)$refundAmount, 2, '.', ''),
        ];
        if ($tradeNo !== '') {
            $bizContent['trade_no'] = $tradeNo;
        }
        if ($remark !== '') {
            $bizContent['refund_reason'] = $remark;
        }
        
        $params = [
            'app_id'      => $this->config['app_id'] ?? '',
            'method'      => 'alipay.trade.refund',
            'format'      => 'json',
            'charset'     => 'UTF-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => date('Y-m-d H:i:s'),
            'version'     => '1.0',
            // 注意：biz_content 的 json_encode 必须与 createOrder 保持一致（不带 JSON_UNESCAPED_UNICODE）。
            // 支付宝验签按 charset=UTF-8 重新拼接签名串，createOrder 已验证此编码方式可成功下单/验签，
            // 退款复用同一套编码可避免“isv.invalid-signature”。退款金额/原因均为数字或 ASCII，无中文差异影响。
            'biz_content' => json_encode($bizContent),
        ];

        $params['sign'] = $this->generateSign($params);

        // 发送请求
        $response = $this->request($params);

        // 无论成败都记录原始响应，便于定位“未知错误”类问题
        Log::info('Alipay退款原始响应', [
            'out_trade_no' => $outTradeNo,
            'response'     => $response,
        ]);

        // 支付宝错误响应体中的 sub_msg 等字段常为 GBK 字节流，decodeResponse 已统一转 UTF-8
        $result = $this->decodeResponse($response);
        if (!is_array($result)) {
            // 响应确实不是合法 JSON（空串 / HTML 错误页 / 网关异常）
            throw new PayException('支付宝退款失败：响应解析失败（非JSON），原始响应前500字：' . mb_substr((string)$response, 0, 500));
        }

        // 系统级错误：支付宝不返回 alipay_trade_refund_response，而是 error_response，
        // 典型场景是签名错误 / app_id 无效 / 私钥与公钥不匹配（isv.*）
        if (isset($result['error_response'])) {
            $err = $result['error_response'];
            $errMsg = ($err['sub_msg'] ?? '') ?: ($err['msg'] ?? '未知错误');
            $subCode = $err['sub_code'] ?? '';
            throw new PayException('支付宝退款失败（系统错误）' . ($subCode !== '' ? "[{$subCode}]" : '') . '：' . $errMsg);
        }

        $resp = $result['alipay_trade_refund_response'] ?? [];
        if (isset($resp['code']) && $resp['code'] == '10000') {
            Log::info('Alipay退款成功', [
                'out_trade_no' => $resp['out_trade_no'] ?? $outTradeNo,
                'trade_no'     => $resp['trade_no'] ?? '',
                'refund_fee'   => $resp['refund_fee'] ?? '',
                'fund_change'  => $resp['fund_change'] ?? '',
            ]);
            return $resp;
        }

        // 业务失败：优先取 sub_msg（业务失败原因），无则取 msg
        $errMsg = ($resp['sub_msg'] ?? '') ?: ($resp['msg'] ?? '未知错误');
        throw new PayException('支付宝退款失败：' . $errMsg);
    }
    
    /**
     * 订单查询
     * 
     * @param string $outTradeNo 商户订单号
     * @return array 订单信息
     * @throws PayException
     */
    public function query(string $outTradeNo): array
    {
        $res = $this->querySafe($outTradeNo);
        if ($res['ok']) {
            return $res['data'];
        }
        throw new PayException(
            '支付宝订单查询失败'
            . ($res['sub_code'] !== '' ? "（{$res['sub_code']}）" : '')
            . '：' . $res['sub_msg']
        );
    }

    /**
     * 订单查询（安全版：业务失败不抛异常，返回结构化结果）
     *
     * 与 query() 的差异：支付宝「业务失败」（如订单不存在 ACQ.TRADE_NOT_EXIST、
     * 系统繁忙 ACQ.SYSTEM_ERROR）不抛异常，而是通过 ok/sub_code 返回。
     * 主动查单兜底逻辑需要据此区分「订单不存在/用户未支付」与「网络或系统异常」，
     * 前者属正常中间态不应告警，后者才需要计入失败重试。
     *
     * @param string $outTradeNo 商户订单号
     * @return array{ok:bool, sub_code:string, sub_msg:string, data:array}
     * @throws PayException 仅网络/网关级异常（request() 内部抛出）
     */
    public function querySafe(string $outTradeNo): array
    {
        $bizContent = [
            'out_trade_no' => $outTradeNo,
        ];

        $params = [
            'app_id' => $this->config['app_id'] ?? '',
            'method' => 'alipay.trade.query',
            'charset' => 'UTF-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0',
            'biz_content' => json_encode($bizContent),
        ];

        $params['sign'] = $this->generateSign($params);

        $response = $this->request($params);
        $result = $this->decodeResponse($response);

        if (!is_array($result)) {
            return [
                'ok' => false,
                'sub_code' => 'RESPONSE_PARSE_FAILED',
                'sub_msg' => '响应解析失败（非JSON）：' . mb_substr((string)$response, 0, 300),
                'data' => [],
            ];
        }

        // 系统级错误：无 alipay_trade_query_response，返回 error_response
        if (isset($result['error_response'])) {
            $err = $result['error_response'];
            return [
                'ok' => false,
                'sub_code' => (string)($err['sub_code'] ?? $err['code'] ?? ''),
                'sub_msg' => (string)($err['sub_msg'] ?? $err['msg'] ?? '未知错误'),
                'data' => [],
            ];
        }

        $resp = $result['alipay_trade_query_response'] ?? [];
        if ((string)($resp['code'] ?? '') === '10000') {
            return ['ok' => true, 'sub_code' => '', 'sub_msg' => '', 'data' => $resp];
        }

        return [
            'ok' => false,
            'sub_code' => (string)($resp['sub_code'] ?? ''),
            'sub_msg' => (string)($resp['sub_msg'] ?? $resp['msg'] ?? '未知错误'),
            'data' => [],
        ];
    }
    
    /**
     * 退款查询
     * 
     * 支付宝退款查询接口：alipay.trade.fastpay.refund.query
     * 注意：支付宝退款查询必须同时提供 out_trade_no（原支付订单号）与
     * out_request_no（退款单号），仅退款单号无法查询，因此方法签名额外接收 $outTradeNo。
     * 
     * @param string $outTradeNo 原商户订单号
     * @param string $outRefundNo 商户退款单号（对应退款时的 out_request_no）
     * @return array 退款查询结果
     * @throws PayException
     */
    public function refundQuery(string $outTradeNo, string $outRefundNo): array
    {
        $bizContent = [
            'out_trade_no'  => $outTradeNo,
            'out_request_no' => $outRefundNo,
        ];

        $params = [
            'app_id'     => $this->config['app_id'] ?? '',
            'method'     => 'alipay.trade.fastpay.refund.query',
            'charset'    => 'UTF-8',
            'sign_type'  => 'RSA2',
            'timestamp'  => date('Y-m-d H:i:s'),
            'version'    => '1.0',
            'biz_content' => json_encode($bizContent),
        ];

        $params['sign'] = $this->generateSign($params);

        $response = $this->request($params);
        $result = $this->decodeResponse($response);

        if (isset($result['alipay_trade_fastpay_refund_query_response']['code']) &&
            $result['alipay_trade_fastpay_refund_query_response']['code'] == '10000') {
            return $result['alipay_trade_fastpay_refund_query_response'];
        }

        throw new PayException('支付宝退款查询失败：' . ($result['alipay_trade_fastpay_refund_query_response']['msg'] ?? '未知错误'));
    }

    /**
     * 关闭订单
     * 
     * @param string $outTradeNo 商户订单号
     * @return array 关闭结果
     * @throws PayException
     */
    public function close(string $outTradeNo): array
    {
        $bizContent = [
            'out_trade_no' => $outTradeNo,
        ];
        
        $params = [
            'app_id' => $this->config['app_id'] ?? '',
            'method' => 'alipay.trade.close',
            'charset' => 'UTF-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0',
            'biz_content' => json_encode($bizContent),
        ];
        
        $params['sign'] = $this->generateSign($params);
        
        $response = $this->request($params);
        $result = $this->decodeResponse($response);

        if (isset($result['alipay_trade_close_response']['code']) &&
            $result['alipay_trade_close_response']['code'] == '10000') {
            return $result['alipay_trade_close_response'];
        }

        throw new PayException('支付宝关闭订单失败');
    }
    
    /**
     * 处理支付宝回调
     * 
     * @return string 响应内容
     */
    public function notify(): string
    {
        // 统一使用框架请求对象，避免 webman 下 $_POST 为空导致验签失败
        $params = request()->post() ?: [];
        setErrLog('Alipay回调：');
        Log::info('Alipay回调：', [
            'params' => $params,
        ]);

        if (empty($params)) {
            Log::warning('Alipay回调：无POST数据');
            return 'fail';
        }

        // 获取签名
        $sign = $params['sign'] ?? '';
        unset($params['sign'], $params['sign_type']);

        // 验证签名
        if (!$this->verifySign($params, $sign)) {
            Log::error('Alipay回调：签名验证失败');
            return 'fail';
        }

        // 处理订单状态
        $outTradeNo = $params['out_trade_no'] ?? '';
        $tradeStatus = $params['trade_status'] ?? '';

        Log::info('Alipay回调：处理订单', [
            'out_trade_no' => $outTradeNo,
            'trade_status' => $tradeStatus,
        ]);

        // 非支付成功状态（如 TRADE_CLOSED）无需业务处理
        if ($tradeStatus != 'TRADE_SUCCESS' && $tradeStatus != 'TRADE_FINISHED') {
            return 'success';
        }

        // 支付成功：真正落地业务，与微信回调处理范式保持一致
        try {
            /** @var PayService $payService */
            $payService = Container::get(PayService::class);
            $record = $payService->getPayRecordByOutTradeNo($outTradeNo);
            if (empty($record) || empty($record->id)) {
                Log::warning('Alipay回调：查无支付记录', ['out_trade_no' => $outTradeNo]);
                // 告知支付宝，避免重复通知风暴
                return 'success';
            }

            $business = $payService->getPayBusiness($record);
            // 幂等：已成功或已退款完成则直接返回 success
            if ($business->isSuccess() || $business->isRefundCompleted()) {
                return 'success';
            }

            // 金额一致性校验：回调 total_amount 与本地本次实付金额误差须 ≤ 0.01（礼包分期取 stage_amount）
            $orderInfo = json_decode($record->order_info, true) ?: [];
            $localAmount = floatval($orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? 0);
            $notifyAmount = floatval($params['total_amount'] ?? 0);
            if ($localAmount > 0 && abs($localAmount - $notifyAmount) > 0.01) {
                Log::error('Alipay回调：金额不一致', [
                    'out_trade_no' => $outTradeNo,
                    'notify' => $notifyAmount,
                    'local' => $localAmount,
                ]);
                return 'fail';
            }

            // 与微信回调一致：以业务单为粒度加锁串行化，锁内二次确认状态后再入账。
            // 否则「异步通知」与「主动查单兜底」可能并发读到同一待支付记录而重复执行
            // PayBusiness::success()（订单状态/业绩/奖金链路重复触发）。
            $tradeNo = (string)($params['trade_no'] ?? '');
            PayBusinessLock::business((string)$record->from_id, function () use ($payService, $record, $tradeNo) {
                // 锁内重新读取数据库状态（实例内存状态可能已被并发流程改写/落后）
                $freshStatus = (new PayRecord())->where('id', $record->id)->value('status');
                if ($freshStatus === null || (int)$freshStatus !== PayBusiness::TRADE_ING) {
                    return;
                }
                $business = $payService->getPayBusiness($record);
                if ($tradeNo !== '') {
                    $business->setTransactionId($tradeNo);
                }
                if ($business->success() === false) {
                    throw new PayException('Alipay回调：业务落地失败 out_trade_no=' . $record->paycode);
                }
            });
            return 'success';
        } catch (LockException $e) {
            // 并发处理中（查单兜底/前一次通知仍在处理）：返回 fail 由支付宝稍后重试，避免漏单
            Log::warning('Alipay回调：交易处理中，稍后重试', ['out_trade_no' => $outTradeNo]);
            return 'fail';
        } catch (\Exception $e) {
            Log::error('Alipay回调：业务处理失败', ['error' => $e->getMessage()]);
            return 'fail';
        }
    }
    
    /**
     * 同步订单信息（仅查询，不落地业务）
     *
     * 说明：本方法只做一次查单并记录日志，**不修改任何订单状态**。
     * 需要「查单结果落地」（成功入账/关闭取消）请使用支付驱动
     * `AlipayPay::sync()`（内部查询后调用 settle() 落地，幂等），
     * 定时兜底入口见 `PayQuerySyncService::syncPendingRecords()`。
     *
     * @param string $outTradeNo 商户订单号
     * @return void
     */
    public function syncOrderInfo(string $outTradeNo): void
    {
        try {
            $result = $this->query($outTradeNo);
            Log::info('Alipay同步订单', ['out_trade_no' => $outTradeNo, 'status' => $result['trade_status']]);
        } catch (\Exception $e) {
            Log::error('Alipay同步订单失败', ['out_trade_no' => $outTradeNo, 'error' => $e->getMessage()]);
        }
    }
    
    /**
     * 生成签名
     * 
     * @param array $params 参数
     * @return string 签名
     */
    protected function generateSign(array $params): string
    {
        ksort($params);
        
        $stringToBeSigned = '';
        foreach ($params as $k => $v) {
            if ($v !== '' && !is_null($v) && $k != 'sign') {
                $stringToBeSigned .= $k . '=' . $v . '&';
            }
        }
        $stringToBeSigned = rtrim($stringToBeSigned, '&');
        
        $privateKey = $this->normalizePrivateKey($this->config['private_key'] ?? '');

        // 自检：最常见的填错是把“证书/公钥”当成“应用私钥”填进来
        $lowerKey = strtolower($privateKey);
        if (str_contains($lowerKey, 'begin certificate') || str_contains($lowerKey, 'public key')) {
            throw new PayException(
                '支付宝私钥配置有误：检测到填入的并非「商户应用私钥」，而是证书或公钥。'
                . '请在支付宝开放平台获取「应用私钥」(RSA2) 填入 private_key，'
                . '支付宝公钥请填到 alipay_public_key 字段。'
            );
        }

        if (!@openssl_sign($stringToBeSigned, $sign, $privateKey, OPENSSL_ALGO_SHA256)) {
            $detail = openssl_error_string() ?: '格式不合法';
            throw new PayException(
                '支付宝私钥签名失败：私钥无法被 OpenSSL 解析（长度 ' . strlen($privateKey)
                . '，OpenSSL 提示：' . $detail . '）。请确认填写的是「商户应用私钥」(RSA2)，'
                . '且未被截断、未混入空格或转义字符。'
            );
        }
        return base64_encode($sign);
    }
    
    /**
     * 验证签名
     * 
     * @param array $params 参数
     * @param string $sign 签名
     * @return bool 验证结果
     */
    protected function verifySign(array $params, string $sign): bool
    {
        ksort($params);
        
        $stringToBeSigned = '';
        foreach ($params as $k => $v) {
            if ($v !== '' && !is_null($v)) {
                $stringToBeSigned .= $k . '=' . $v . '&';
            }
        }
        $stringToBeSigned = rtrim($stringToBeSigned, '&');
        
        $publicKey = $this->normalizePublicKey($this->config['alipay_public_key'] ?? '');
        return openssl_verify($stringToBeSigned, base64_decode($sign), $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * 规范化商户应用私钥：兼容 PKCS#1 与 PKCS#8，
     * 并修正配置存储时可能出现的字面 \n 或缺失换行导致私钥无法解析的问题。
     */
    private function normalizePrivateKey(string $key): string
    {
        // 兼容数据库/传输过程中把换行变成字面 \n、\r\n 或双重转义 \\n 的情况
        $key = str_replace(["\r\n", "\r", '\\\\n', '\\n'], "\n", $key);
        $key = trim($key);
        if ($key === '') {
            return $key;
        }

        if (str_contains($key, '-----BEGIN')) {
            // 已是 PEM 格式：剥离所有空白后按 64 列重新换行，修复首尾空格/错乱换行
            $body = preg_replace('/\s+/', '', preg_replace('/-----.*?-----/', '', $key));
            $b64 = wordwrap($body, 64, "\n", true);
            if (str_contains($key, 'RSA PRIVATE KEY')) {
                return "-----BEGIN RSA PRIVATE KEY-----\n" . $b64 . "\n-----END RSA PRIVATE KEY-----";
            }
            return "-----BEGIN PRIVATE KEY-----\n" . $b64 . "\n-----END PRIVATE KEY-----";
        }

        // 纯 base64：优先 PKCS#8，回退 PKCS#1
        $b64 = wordwrap(preg_replace('/\s+/', '', $key), 64, "\n", true);
        $pkcs8 = "-----BEGIN PRIVATE KEY-----\n" . $b64 . "\n-----END PRIVATE KEY-----";
        if (@openssl_pkey_get_private($pkcs8) !== false) {
            return $pkcs8;
        }
        return "-----BEGIN RSA PRIVATE KEY-----\n" . $b64 . "\n-----END RSA PRIVATE KEY-----";
    }

    /**
     * 规范化支付宝公钥（X.509 SubjectPublicKeyInfo 格式）。
     */
    private function normalizePublicKey(string $key): string
    {
        $key = trim(str_replace('\\n', "\n", $key));
        if ($key === '') {
            return $key;
        }
        if (str_contains($key, '-----BEGIN')) {
            return $key;
        }
        return "-----BEGIN PUBLIC KEY-----\n" . wordwrap($key, 64, "\n", true) . "\n-----END PUBLIC KEY-----";
    }
    
    /**
     * 发送HTTP请求
     * 
     * @param array $params 请求参数
     * @return string 响应内容
     * @throws PayException
     */
    /**
     * 解析支付宝响应为数组。
     * 支付宝错误响应中的 sub_msg 等字段常为 GBK 字节流，直接 json_decode 会因含
     * 无效 UTF-8 序列返回 null。先转成合法 UTF-8 再解码。
     *
     * @return array|null 解析成功返回数组，失败返回 null
     */
    protected function decodeResponse(string $response): ?array
    {
        $utf8 = mb_convert_encoding($response, 'UTF-8', 'UTF-8,GBK,GB2312');
        if ($utf8 === false || $utf8 === '') {
            $utf8 = (string)$response;
        }
        $result = json_decode($utf8, true);
        return is_array($result) ? $result : null;
    }

    protected function request(array $params): string
    {
        $gateway = $this->isSandbox ? self::SANDBOX_GATEWAY : self::GATEWAY;
        $postData = http_build_query($params);

        // 优先使用 curl（未被 disable_functions 禁用时）；否则降级到 stream 实现，
        // 兼容生产环境禁用 curl_exec 的场景（见 php.ini disable_functions）
        if (function_exists('curl_exec') && function_exists('curl_init')) {
            return $this->requestByCurl($gateway, $postData);
        }
        return $this->requestByStream($gateway, $postData);
    }

    /**
     * 基于 curl 发送请求（默认实现）
     */
    private function requestByCurl(string $gateway, string $postData): string
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $gateway);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // 开启 TLS 证书校验，防止中间人伪造支付宝响应
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        // 注意：必须用系统 CA 库，不能用 alipayRootCert.pem（那是响应验签根证书，非公共 TLS CA）
        $caFile = $this->pickTlsCaFile();
        if ($caFile !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $caFile);
        }
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new PayException('Alipay请求失败：' . $error);
        }

        curl_close($ch);
        return $response;
    }

    /**
     * 基于 stream_socket_client 发送 HTTPS POST（curl 被禁用时的降级实现）
     * 不依赖 allow_url_fopen，且能拿到确切的错误信息。
     * 依赖 stream_socket_client / stream_socket_enable_crypto（通常不在 disable_functions 中）。
     */
    private function requestByStream(string $gateway, string $postData): string
    {
        $parts = parse_url($gateway);
        $host = $parts['host'] ?? '';
        $port = $parts['port'] ?? 443;
        $path = $parts['path'] ?? '/';
        if (!empty($parts['query'])) {
            $path .= '?' . $parts['query'];
        }

        // 注意：TLS 证书链校验必须用系统 CA 库（openapi.alipay.com 由 DigiCert 签发），
        // alipayRootCert.pem 是支付宝响应验签根证书，做 cafile 会导致证书链验证失败
        $caFile = $this->pickTlsCaFile();
        $caExists = $caFile !== null && is_file($caFile);
        $cryptoOpts = [
            'crypto_method' => STREAM_CRYPTO_METHOD_TLS_CLIENT,
            'peer_name'     => $host,
            'verify_peer'   => true,
            'verify_peer_name' => true,
        ];
        if ($caExists) {
            $cryptoOpts['cafile'] = $caFile;
        }

        // 诊断日志：一次性记录连接所需的全部上下文，便于失败定位
        Log::info('Alipay stream 请求诊断', [
            'gateway'        => $gateway,
            'host'           => $host,
            'port'           => $port,
            'path'           => $path,
            'ca_file'        => $caFile,
            'ca_exists'      => $caExists,
            'verify_peer'    => true,
            'allow_url_fopen' => ini_get('allow_url_fopen'),
            'openssl_loaded' => extension_loaded('openssl'),
        ]);

        $ctx = stream_context_create([
            'ssl' => $cryptoOpts,
        ]);

        $remote = 'tls://' . $host . ':' . $port;
        $fp = @stream_socket_client(
            $remote,
            $errno,
            $errstr,
            30,
            STREAM_CLIENT_CONNECT,
            $ctx
        );
        if ($fp === false) {
            // TLS 握手失败时 PHP 不填充 errno/errstr，真正的 OpenSSL 错误在 warning 中，
            // 因此必须读取 error_get_last()，否则只能看到空的 errno=0/errstr=""
            $lastError = error_get_last();
            Log::error('Alipay stream 连接失败', [
                'remote'    => $remote,
                'errno'     => $errno,
                'errstr'    => $errstr,
                'php_last_error' => $lastError,
                'ca_file'   => $caFile,
                'ca_exists' => $caExists,
                'openssl_loaded' => extension_loaded('openssl'),
            ]);
            $detail = ($lastError['message'] ?? '') ?: ($errstr ?: '未知网络错误');
            throw new PayException('Alipay请求失败（stream）：连接失败 [' . $errno . '] ' . $detail);
        }

        $request = "POST {$path} HTTP/1.1\r\n"
            . "Host: {$host}\r\n"
            . "Content-Type: application/x-www-form-urlencoded\r\n"
            . "Content-Length: " . strlen($postData) . "\r\n"
            . "Connection: close\r\n"
            . "\r\n"
            . $postData;

        fwrite($fp, $request);

        $raw = '';
        while (!feof($fp)) {
            $chunk = fread($fp, 8192);
            if ($chunk === false) {
                Log::error('Alipay stream 读取响应异常（fread 返回 false）', [
                    'host' => $host,
                    'port' => $port,
                ]);
                break;
            }
            if ($chunk === '') {
                break;
            }
            $raw .= $chunk;
        }
        fclose($fp);

        if ($raw === '') {
            Log::error('Alipay stream 响应为空', [
                'host' => $host,
                'port' => $port,
            ]);
            throw new PayException('Alipay请求失败（stream）：响应为空');
        }

        // 分离 HTTP 头与主体
        $pos = strpos($raw, "\r\n\r\n");
        if ($pos === false) {
            return $raw;
        }
        $header = substr($raw, 0, $pos);
        $body = substr($raw, $pos + 4);

        // 处理 Transfer-Encoding: chunked
        if (stripos($header, 'Transfer-Encoding: chunked') !== false) {
            $body = $this->decodeChunked($body);
        }
        // 处理 gzip（少数网关可能返回）
        if (stripos($header, 'Content-Encoding: gzip') !== false) {
            $decoded = @gzdecode($body);
            if ($decoded !== false) {
                $body = $decoded;
            }
        }

        return $body;
    }

    /**
     * 选择用于 TLS 服务器证书链校验的 CA 文件。
     *
     * 重要：alipayRootCert.pem 是支付宝「应用公钥证书模式」用于响应验签的内部根证书
     * （CN=ROOTCA, O=NRCAC），并非公共 TLS CA。openapi.alipay.com 的服务器证书由
     * DigiCert 等公共 CA 签发，若用 alipayRootCert.pem 作为 cafile，verify_peer=true
     * 时证书链验证必然失败（表现为 stream_socket_client 返回 false 且 errno=0）。
     *
     * 优先级：系统 CA 库 > PHP openssl.cafile 默认 > （兜底）支付宝根证书。
     *
     * @return string|null null 表示不指定 CA（PHP 走自身默认配置）
     */
    private function pickTlsCaFile(): ?string
    {
        // 各主流 Linux 发行版 / macOS 的系统 CA 库路径
        $candidates = [
            '/etc/ssl/certs/ca-certificates.crt',   // Debian/Ubuntu/CentOS
            '/etc/pki/tls/certs/ca-bundle.crt',     // RHEL/Fedora/CentOS
            '/etc/pki/tls/cacert.pem',              // RHEL 旧版
            '/etc/ssl/ca-bundle.pem',               // SUSE/openSUSE
            '/usr/local/etc/openssl/cert.pem',      // macOS Homebrew
            '/etc/ssl/cert.pem',                    // macOS
        ];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                return $file;
            }
        }

        // PHP openssl.cafile 默认配置（部分环境未配置则为空）
        $iniCa = (string)ini_get('openssl.cafile');
        if ($iniCa !== '' && is_file($iniCa) && is_readable($iniCa)) {
            return $iniCa;
        }

        // 最后兜底：支付宝根证书（大概率验证失败，仅保证不因缺 CA 直接报错）
        $alipayCa = runtime_path('certs/alipayRootCert.pem');
        if (is_file($alipayCa) && is_readable($alipayCa)) {
            return $alipayCa;
        }

        return null;
    }

    /**
     * 解析 chunked 传输编码的响应体
     */
    private function decodeChunked(string $body): string
    {
        $result = '';
        $offset = 0;
        while ($offset < strlen($body)) {
            $lineEnd = strpos($body, "\r\n", $offset);
            if ($lineEnd === false) {
                break;
            }
            $chunkSize = hexdec(trim(substr($body, $offset, $lineEnd - $offset)));
            if ($chunkSize <= 0) {
                break;
            }
            $result .= substr($body, $lineEnd + 2, $chunkSize);
            $offset = $lineEnd + 2 + $chunkSize + 2; // 跳过 \r\n
        }
        return $result;
    }
}
