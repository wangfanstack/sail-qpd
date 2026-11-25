<?php
/**
 * 汇聚支付服务类 (JainpayService)
 * 
 * 封装汇聚支付(Jainpay/Joinpay) SDK核心功能
 * 支持：支付、退款、订单查询、回调处理
 * 
 * @author Nermif
 * @date 2025/02/11
 */

namespace app\common\service\jainpay;

use app\common\exceptions\PayException;
use support\Log;

/**
 * 汇聚支付服务
 * 
 * 接口文档参考：Joinpay聚合支付API
 * 签名方式：MD5 或 RSA
 * 编码格式：UTF-8
 */
class JainpayService
{
    /**
     * 支付网关地址 - 正式环境
     */
    const GATEWAY_PROD = 'https://www.joinpay.com/trade/';
    
    /**
     * 支付网关地址 - 测试环境
     */
    const GATEWAY_TEST = 'https://www.joinpay.com/trade/';
    
    /**
     * 接口地址常量
     */
    const UNI_PAY_URL = 'uniPayApi.action';           // 统一支付接口
    const ORDER_QUERY_URL = 'queryOrder.action';      // 订单查询接口
    const REFUND_URL = 'refund.action';               // 退款接口
    
    /**
     * 交易类型映射
     */
    const FRP_CODE_MAP = [
        'WEIXIN_NATIVE' => '微信扫码(主扫)',
        'WEIXIN_CARD' => '微信刷卡(被扫)',
        'WEIXIN_APP3' => '微信APP+支付',
        'WEIXIN_H5' => '微信H5支付',
        'WEIXIN_GZH' => '微信公众号支付',
        'WEIXIN_XCX' => '微信小程序支付',
        'ALIPAY_NATIVE' => '支付宝扫码(主扫)',
        'ALIPAY_CARD' => '支付宝刷卡(被扫)',
        'ALIPAY_APP' => '支付宝APP支付',
        'ALIPAY_H5' => '支付宝H5支付',
        'ALIPAY_FWC' => '支付宝服务窗',
    ];
    
    /**
     * 配置信息
     * @var array
     */
    protected array $config;
    
    /**
     * 是否测试环境
     * @var bool
     */
    protected bool $isTest = false;
    
    /**
     * 签名类型：1=MD5, 2=RSA
     * @var int
     */
    protected int $signType = 1;
    
    /**
     * 构造函数
     * 
     * @param array $config 配置信息
     *        - merchant_no: 商户编号
     *        - key_md5: MD5密钥
     *        - private_key: RSA私钥（signType=2时使用）
     *        - sign_type: 签名类型 1=MD5, 2=RSA
     *        - gateway: 网关地址（可选，默认使用常量）
     *        - test: 是否测试环境
     */
    public function __construct(array $config = [])
    {
        // 如果外部未传递配置或配置为空，自动从配置文件读取
        if (empty($config) || empty($config['merchant_no'])) {
            $defaultConfig = config('pay.jainPay', []);
            $config = array_merge($defaultConfig, $config);
        }
        
        $this->config = $config;
        $this->isTest = $config['test'] ?? false;
        $this->signType = $config['sign_type'] ?? 1;
        
        Log::info('JainpayService初始化', [
            'merchant_no' => $config['merchant_no'] ?? 'EMPTY!',
            'sign_type' => $this->signType,
            'is_test' => $this->isTest,
            'config_source' => empty($config['merchant_no']) ? 'default' : 'provided',
            'config_provided' => !empty($config),
        ]);
    }
    
    /**
     * 创建支付订单
     * 
     * @param string $orderNo 商户订单号
     * @param string $amount 订单金额（元）
     * @param string $productName 商品名称
     * @param array $options 可选参数
     *        - product_desc: 商品描述
     *        - mp: 公用回传参数
     *        - return_url: 页面通知地址
     *        - notify_url: 服务器异步通知地址
     *        - frp_code: 交易类型（如 WEIXIN_NATIVE）
     *        - openid: 微信openid（JSAPI支付需要）
     *        - sub_merchant_no: 子商户号
     *        - app_id: APPID
     *        - terminal_no: 终端号
     * @return array 支付结果
     * @throws PayException
     */
    public function create(string $orderNo, string $amount, string $productName, array $options = []): array
    {
        // 构建请求参数
        $params = [
            'p0_Version' => '1.0',                          // 版本号
            'p1_MerchantNo' => $this->config['merchant_no'] ?? '',  // 商户编号
            'p2_OrderNo' => $orderNo,                       // 商户订单号
            'p3_Amount' => sprintf('%.2f', $amount),       // 订单金额（保留2位小数）
            'p4_Cur' => '1',                                // 交易币种（1=人民币）
            'p5_ProductName' => $productName,              // 商品名称
            'p6_ProductDesc' => $options['product_desc'] ?? $productName,  // 商品描述
            'p7_Mp' => $options['mp'] ?? '',               // 公用回传参数
            'p8_ReturnUrl' => $options['return_url'] ?? '', // 页面通知地址
            'p9_NotifyUrl' => $this->config['notify_url'] ?? '', // 服务器异步通知地址
            'q1_FrpCode' => $options['frp_code'] ?? 'WEIXIN_NATIVE',  // 交易类型
            'q2_MerchantBankCode' => $options['bank_code'] ?? '',  // 银行商户编码
            'q3_SubMerchantNo' => $options['sub_merchant_no'] ?? '',  // 子商户号
            'q4_IsShowPic' => $options['is_show_pic'] ?? '0',  // 是否展示图片
            'q5_OpenId' => $options['openid'] ?? '',       // 微信Openid
            'q6_AuthCode' => $options['auth_code'] ?? '',  // 付款码数字
            'q7_AppId' => $options['app_id'] ?? '',        // APPID
            'q8_TerminalNo' => $options['terminal_no'] ?? '',  // 终端号
            'q9_TransactionModel' => $options['transaction_model'] ?? '',  // 交易模式
            'qa_TradeMerchantNo' => $this->config['trade_merchant_no'] ?? '',  // 报备商户号
        ];
        
        // 过滤空值参数
        $params = array_filter($params, function ($value) {
            return $value !== '' && $value !== null;
        });
        setErrLog('签名前数据');
        setErrLog(json_encode($params));
        
        // 生成签名
        $params['hmac'] = $this->generateSign($params);
        setErrLog($params['hmac']);
        
        Log::info('Jainpay创建支付订单', [
            'order_no' => $orderNo,
            'amount' => $amount,
            'frp_code' => $params['q1_FrpCode'],
        ]);
        
        // 发送请求
        $response = $this->request(self::UNI_PAY_URL, $params);

        // 解析响应
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // 可能是直接返回的HTML或XML格式
            parse_str($response, $result);
        }
        setErrLog('RA_结果');
        setErrLog($result['ra_Code']);
        
        // 检查响应状态
        if (!isset($result['ra_Code']) || $result['ra_Code'] !== 100) {
            setErrLog('RA_进来');
            setErrLog(json_encode($result));
            throw new PayException('汇聚支付创建订单失败：' . ($result['rb_CodeMsg'] ?? '未知错误'));
        }
        
        Log::info('Jainpay创建订单成功', [
            'order_no' => $orderNo,
            'result' => $result,
        ]);
        
        return [
            'order_no' => $orderNo,
            'trade_no' => $result['r2_TrxNo'] ?? '',  // 汇聚交易号
            'amount' => $amount,
            'pay_data' => $result,
            'pay_url' => $result['rc_Result'] ?? '',  // 支付链接（如有）
            'pay_qr' => $result['rd_Pic'] ?? '',      // 支付二维码（如有）
        ];
    }
    
    /**
     * 订单退款
     * 
     * @param string $orderNo 原商户订单号
     * @param string $refundOrderNo 退款订单号
     * @param string $refundAmount 退款金额
     * @param array $options 可选参数
     *        - reason: 退款原因
     *        - notify_url: 异步通知地址
     * @return array 退款结果
     * @throws PayException
     */
    public function refund(string $orderNo, string $refundOrderNo, string $refundAmount, array $options = []): array
    {
        $params = [
            'p1_MerchantNo' => $this->config['merchant_no'] ?? '',  // 商户编号
            'p2_OrderNo' => $orderNo,                       // 原商户订单号
            'p3_RefundOrderNo' => $refundOrderNo,          // 商户退款订单号
            'p4_RefundAmount' => sprintf('%.2f', $refundAmount),  // 退款金额
            'p5_RefundReason' => $options['reason'] ?? '订单退款',  // 退款原因
            'p6_NotifyUrl' => $options['notify_url'] ?? '', // 异步通知地址
        ];
        
        // 生成签名
        $params['hmac'] = $this->generateSign($params);
        
        Log::info('Jainpay退款', [
            'order_no' => $orderNo,
            'refund_order_no' => $refundOrderNo,
            'amount' => $refundAmount,
        ]);
        
        // 发送请求
        $response = $this->request(self::REFUND_URL, $params);
        
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            parse_str($response, $result);
        }
        
        // 检查响应状态
        if (!isset($result['r1_Code']) || $result['r1_Code'] !== '100') {
            throw new PayException('汇聚退款失败：' . ($result['r2_Msg'] ?? '未知错误'));
        }
        
        Log::info('Jainpay退款成功', [
            'order_no' => $orderNo,
            'refund_order_no' => $refundOrderNo,
        ]);
        
        return [
            'refund_id' => $result['r2_TrxNo'] ?? '',  // 汇聚退款交易号
            'out_refund_no' => $refundOrderNo,
            'amount' => $refundAmount,
            'result' => $result,
        ];
    }
    
    /**
     * 订单查询
     * 
     * @param string $orderNo 商户订单号
     * @return array 订单信息
     * @throws PayException
     */
    public function query(string $orderNo): array
    {
        $params = [
            'p1_MerchantNo' => $this->config['merchant_no'] ?? '',  // 商户编号
            'p2_OrderNo' => $orderNo,                       // 商户订单号
        ];
        
        // 生成签名
        $params['hmac'] = $this->generateSign($params);
        
        Log::info('Jainpay订单查询', ['order_no' => $orderNo]);
        
        // 发送请求
        $response = $this->request(self::ORDER_QUERY_URL, $params);
        
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            parse_str($response, $result);
        }
        
        // 检查响应状态
        if (!isset($result['r1_Code']) || $result['r1_Code'] !== '100') {
            throw new PayException('汇聚订单查询失败：' . ($result['r2_Msg'] ?? '未知错误'));
        }
        
        return [
            'trade_no' => $result['r2_TrxNo'] ?? '',        // 汇聚交易号
            'out_trade_no' => $result['r5_OrderNo'] ?? $orderNo,  // 商户订单号
            'amount' => $result['r3_Amount'] ?? '0',       // 订单金额
            'status' => $result['r6_Status'] ?? '',        // 交易状态
            'pay_time' => $result['r7_PayTime'] ?? '',     // 支付时间
            'result' => $result,
        ];
    }
    
    /**
     * 处理汇聚回调通知
     * 
     * @param array $inputParams 外部传入的回调参数
     * @return array 回调数据
     */
    public function notify(array $inputParams = []): array
    {
        $params = $inputParams;
        
        if (empty($params)) {
            Log::error('Jainpay回调参数为空');
            throw new PayException('回调参数为空');
        }
        
        // 对所有参数进行URL解码
        $params = $this->urlDecodeParams($params);

        Log::info('Jainpay回调通知（解码后）', ['params' => $params]);
        
        // 验证签名
        $hmac = $params['hmac'] ?? '';
        unset($params['hmac']);
        
        if (!$this->verifySign($params, $hmac)) {
            Log::error('Jainpay回调签名验证失败', ['params' => $params, 'hmac' => $hmac]);
            throw new PayException('回调签名验证失败');
        }
        
        // 处理订单状态 - 兼容不同的参数名称
        $orderNo = $params['r2_OrderNo'] ?? $params['p2_OrderNo'] ?? '';
        $tradeStatus = $params['r6_Status'] ?? $params['p6_Status'] ?? '';
        
        Log::info('Jainpay回调验签成功', [
            'order_no' => $orderNo,
            'status' => $tradeStatus,
        ]);
        
        return [
            'order_no' => $orderNo,
            'trade_no' => $params['r7_TrxNo'] ?? $params['r2_TrxNo'] ?? '',
            'amount' => $params['r3_Amount'] ?? '0',
            'status' => $tradeStatus,
            'pay_time' => $params['ra_PayTime'] ?? $params['r7_PayTime'] ?? '',
            'params' => $params,
        ];
    }
    
    /**
     * 生成响应字符串（用于回调返回）
     * 
     * @param bool $success 是否成功
     * @return string
     */
    public function response(bool $success = true): string
    {
        return $success ? 'success' : 'fail';
    }
    
    /**
     * 同步订单信息
     * 
     * @param string $orderNo 商户订单号
     * @return array 订单信息
     */
    public function syncOrderInfo(string $orderNo): array
    {
        try {
            $result = $this->query($orderNo);
            Log::info('Jainpay同步订单', [
                'order_no' => $orderNo,
                'status' => $result['status'],
            ]);
            return $result;
        } catch (\Exception $e) {
            Log::error('Jainpay同步订单失败', [
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * 关闭订单
     * 
     * 注意：汇聚支付不直接支持关闭订单，通过查询订单状态处理
     * 
     * @param string $orderNo 商户订单号
     * @return array
     */
    public function close(string $orderNo): array
    {
        try {
            $result = $this->query($orderNo);
            $status = $result['status'] ?? '';
            
            // 如果订单未支付，可以视为关闭
            if ($status !== '100') {
                return [
                    'success' => true,
                    'msg' => '订单未支付，可视为已关闭',
                    'out_trade_no' => $orderNo,
                ];
            }
            
            throw new PayException('汇聚订单已支付，无法关闭');
            
        } catch (\Exception $e) {
            Log::error('Jainpay关闭订单失败', [
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            throw new PayException('汇聚关闭订单失败：' . $e->getMessage());
        }
    }
    
    /**
     * 生成签名
     * 
     * @param array $params 参数
     * @return string 签名值
     */
    protected function generateSign(array $params): string
    {
        // 参数按照 key 排序
        ksort($params);
        
        // 拼接参数值
        $paramString = '';
        foreach ($params as $key => $value) {
            if ($value !== '' && $value !== null && $key !== 'hmac') {
                $paramString .= $value;
            }
        }
        
        if ($this->signType == 1) {
            // MD5签名
            $key = $this->config['key_md5'] ?? '';
            return md5($paramString . $key);
        } else {
            // RSA签名
            $privateKey = $this->config['private_key'] ?? '';
            if (empty($privateKey)) {
                throw new PayException('RSA私钥未配置');
            }
            
            $privateKey = "-----BEGIN RSA PRIVATE KEY-----\n" . 
                          wordwrap($privateKey, 64, "\n", true) . 
                          "\n-----END RSA PRIVATE KEY-----";
            
            openssl_sign($paramString, $sign, $privateKey, OPENSSL_ALGO_MD5);
            return base64_encode($sign);
        }
    }
    
    /**
     * 验证签名
     * 
     * @param array $params 参数
     * @param string $hmac 签名值
     * @return bool 验证结果
     */
    protected function verifySign(array $params, string $hmac): bool
    {
        $generated = $this->generateSign($params);
        return strcasecmp($generated, $hmac) === 0;
    }
    
    /**
     * 发送HTTP请求
     * 
     * @param string $path 接口路径
     * @param array $params 请求参数
     * @return string 响应内容
     * @throws PayException
     */
    protected function request(string $path, array $params): string
    {
        $gateway = $this->isTest ? self::GATEWAY_TEST : self::GATEWAY_PROD;
        $url = rtrim($gateway, '/') . '/' . $path;
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new PayException('汇聚支付请求失败：' . $error);
        }
        
        curl_close($ch);
        
        return $response;
    }
    
    /**
     * 根据支付方式获取交易类型
     * 
     * @param int $payment 支付方式编号（100/101/106/107/108/109/110/111）
     * @return string 交易类型代码
     */
    public static function getFrpCodeByPayment(int $payment): string
    {
        return match ($payment) {
            100, 108 => 'WEIXIN_APP3',      // 微信APP / 微信扫码
            106 => 'WEIXIN_NATIVE',          // 微信扫码
            110 => 'WEIXIN_H5',              // 微信H5
            101, 109 => 'ALIPAY_NATIVE',     // 支付宝 / 支付宝扫码
            107 => 'ALIPAY_NATIVE',          // 支付宝扫码
            111 => 'ALIPAY_H5',              // 支付宝H5
            default => 'WEIXIN_NATIVE',
        };
    }
    
    /**
     * 对参数数组进行URL解码
     * 
     * @param array $params 参数数组
     * @return array 解码后的参数数组
     */
    private function urlDecodeParams(array $params): array
    {
        $decodedParams = [];
        foreach ($params as $key => $value) {
            if (is_string($value)) {
                // 执行URL解码，处理多次编码的情况
                $decodedValue = $this->recursiveUrlDecode($value);
                $decodedParams[$key] = $decodedValue;
            } else if (is_array($value)) {
                // 递归处理嵌套数组
                $decodedParams[$key] = $this->urlDecodeParams($value);
            } else {
                $decodedParams[$key] = $value;
            }
        }
        return $decodedParams;
    }
    
    /**
     * 递归执行URL解码，处理多次编码的情况
     * 
     * @param string $value 待解码的字符串
     * @return string 解码后的字符串
     */
    private function recursiveUrlDecode(string $value): string
    {
        $decoded = urldecode($value);
        // 检查是否还需要进一步解码
        if ($decoded !== $value) {
            return $this->recursiveUrlDecode($decoded);
        }
        return $decoded;
    }
}
