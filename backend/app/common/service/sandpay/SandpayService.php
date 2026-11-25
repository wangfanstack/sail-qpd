<?php
/**
 * 杉德支付服务类
 * 封装杉德支付SDK核心功能
 */

namespace app\common\service\sandpay;

use app\common\exceptions\PayException;
use support\Log;

/**
 * 杉德支付服务
 * 
 * 功能列表：
 * - 创建支付订单
 * - 订单退款
 * - 订单查询
 * - 关闭订单
 * - 处理回调通知
 */
class SandpayService
{
    /**
     * 杉德支付网关
     */
    protected string $gateway;
    
    /**
     * 配置信息
     */
    protected array $config;
    
    /**
     * 构造函数
     * 
     * @param array $config 配置信息
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->gateway = $config['gateway'] ?? 'https://cashier.sandpay.com.cn/';
    }
    
    /**
     * 创建杉德支付订单
     * 
     * @param array $orderData 订单数据
     *        - order_no: 商户订单号
     *        - amount: 支付金额
     *        - body: 订单描述
     *        - pay_type: 支付类型（wechat/alipay）
     *        - trade_type: 交易类型（NATIVE/JSAPI/APP）
     *        - openid: 用户openid（JSAPI需要）
     *        - return_url: 同步回调地址
     *        - notify_url: 异步回调地址
     * @return array 支付结果
     * @throws PayException
     */
    public function create(array $orderData): array
    {
        $params = [
            'mer_no' => $this->config['merchant_no'] ?? '',
            'order_no' => $orderData['order_no'],
            'amount' => $this->formatAmount($orderData['amount']),
            'body' => $orderData['body'] ?? '订单支付',
            'attach' => $orderData['attach'] ?? '',
            'pay_type' => $orderData['pay_type'] ?? 'wechat',
            'trade_type' => $orderData['trade_type'] ?? 'NATIVE',
            'notify_url' => $orderData['notify_url'] ?? $this->config['notify_url'] ?? '',
            'return_url' => $orderData['return_url'] ?? $this->config['return_url'] ?? '',
            'create_time' => date('Y-m-d H:i:s'),
        ];
        
        if (!empty($orderData['openid'])) {
            $params['openid'] = $orderData['openid'];
        }
        
        // 生成签名
        $params['sign'] = $this->generateSign($params);
        
        Log::info('SandPay创建订单', [
            'order_no' => $orderData['order_no'],
            'pay_type' => $params['pay_type'],
            'trade_type' => $params['trade_type'],
        ]);
        
        // 根据交易类型返回不同格式的数据
        if ($params['trade_type'] == 'NATIVE') {
            // 扫码支付：调用接口获取二维码
            $response = $this->request('/order/create', $params);
            $result = json_decode($response, true);
            
            if (!isset($result['code']) || $result['code'] != '000000') {
                throw new PayException('杉德支付创建订单失败：' . ($result['msg'] ?? '未知错误'));
            }
            
            return [
                'pay_qr' => $result['data']['pay_url'] ?? '',
                'pay_data' => $result['data'],
            ];
        } else {
            // APP/JSAPI支付：返回支付参数
            return [
                'pay_data' => $params,
                'pay_url' => $this->gateway . '/order/pay?' . http_build_query($params),
            ];
        }
    }
    
    /**
     * 订单退款
     * 
     * @param string $outTradeNo 原商户订单号
     * @param string $refundOrderNo 退款订单号
     * @param string $refundAmount 退款金额
     * @param string $remark 退款备注
     * @return array 退款结果
     * @throws PayException
     */
    public function refund(string $outTradeNo, string $refundOrderNo, string $refundAmount, string $remark = ''): array
    {
        $params = [
            'mer_no' => $this->config['merchant_no'] ?? '',
            'order_no' => $outTradeNo,
            'refund_order_no' => $refundOrderNo,
            'refund_amount' => $this->formatAmount($refundAmount),
            'remark' => $remark,
            'create_time' => date('Y-m-d H:i:s'),
        ];
        
        $params['sign'] = $this->generateSign($params);
        
        $response = $this->request('/order/refund', $params);
        $result = json_decode($response, true);
        
        if (!isset($result['code']) || $result['code'] != '000000') {
            throw new PayException('杉德退款失败：' . ($result['msg'] ?? '未知错误'));
        }
        
        Log::info('SandPay退款成功', [
            'order_no' => $outTradeNo,
            'refund_order_no' => $refundOrderNo,
        ]);
        
        return [
            'refund_id' => $result['data']['refund_id'] ?? '',
            'out_refund_no' => $refundOrderNo,
        ];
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
        $params = [
            'mer_no' => $this->config['merchant_no'] ?? '',
            'order_no' => $outTradeNo,
            'create_time' => date('Y-m-d H:i:s'),
        ];
        
        $params['sign'] = $this->generateSign($params);
        
        $response = $this->request('/order/query', $params);
        $result = json_decode($response, true);
        
        if (!isset($result['code']) || $result['code'] != '000000') {
            throw new PayException('杉德订单查询失败：' . ($result['msg'] ?? '未知错误'));
        }
        
        $data = $result['data'] ?? [];
        
        return [
            'trade_no' => $data['trade_no'] ?? '',
            'out_trade_no' => $data['order_no'] ?? $outTradeNo,
            'total_amount' => $data['amount'] ?? '0',
            'status' => $data['status'] ?? '',
        ];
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
        $params = [
            'mer_no' => $this->config['merchant_no'] ?? '',
            'order_no' => $outTradeNo,
            'create_time' => date('Y-m-d H:i:s'),
        ];
        
        $params['sign'] = $this->generateSign($params);
        
        $response = $this->request('/order/close', $params);
        $result = json_decode($response, true);
        
        if (!isset($result['code']) || $result['code'] != '000000') {
            throw new PayException('杉德关闭订单失败：' . ($result['msg'] ?? '未知错误'));
        }
        
        Log::info('SandPay关闭订单成功', ['order_no' => $outTradeNo]);
        
        return [
            'success' => true,
            'out_trade_no' => $outTradeNo,
        ];
    }
    
    /**
     * 处理杉德回调通知
     * 
     * @return string 响应内容（success/fail）
     */
    public function notify(): string
    {
        $params = $_POST;
        
        if (empty($params)) {
            $input = file_get_contents('php://input');
            $params = json_decode($input, true) ?? [];
        }
        
        if (empty($params)) {
            Log::warning('SandPay回调：无数据');
            return 'fail';
        }
        
        // 获取签名
        $sign = $params['sign'] ?? '';
        unset($params['sign']);
        
        // 验证签名
        if (!$this->verifySign($params, $sign)) {
            Log::error('SandPay回调：签名验证失败');
            return 'fail';
        }
        
        $orderNo = $params['order_no'] ?? '';
        $status = $params['status'] ?? '';
        
        Log::info('SandPay回调：处理订单', [
            'order_no' => $orderNo,
            'status' => $status,
        ]);
        
        // 处理成功状态
        if ($status == 'SUCCESS') {
            try {
                // 这里调用业务逻辑处理成功订单
                return 'success';
            } catch (\Exception $e) {
                Log::error('SandPay回调：业务处理失败', ['error' => $e->getMessage()]);
                return 'fail';
            }
        }
        
        return 'success';
    }
    
    /**
     * 同步订单信息
     * 
     * @param string $outTradeNo 商户订单号
     * @return void
     */
    public function syncOrderInfo(string $outTradeNo): void
    {
        try {
            $result = $this->query($outTradeNo);
            Log::info('SandPay同步订单', [
                'order_no' => $outTradeNo,
                'status' => $result['status'],
            ]);
            // 这里可以调用业务逻辑更新订单状态
        } catch (\Exception $e) {
            Log::error('SandPay同步订单失败', [
                'order_no' => $outTradeNo,
                'error' => $e->getMessage(),
            ]);
        }
    }
    
    /**
     * 格式化金额（转为分）
     * 
     * @param string $amount 金额（元）
     * @return string 金额（分）
     */
    protected function formatAmount(string $amount): string
    {
        return (string)(round(floatval($amount) * 100));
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
        
        $string = '';
        foreach ($params as $k => $v) {
            if ($v !== '' && !is_null($v) && $k != 'sign') {
                $string .= $k . '=' . $v . '&';
            }
        }
        $string = rtrim($string, '&');
        
        $key = $this->config['md5_key'] ?? '';
        return md5($string . '&key=' . $key);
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
        return $this->generateSign($params) === $sign;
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
        $url = rtrim($this->gateway, '/') . $path;
        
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
            throw new PayException('SandPay请求失败：' . $error);
        }
        
        curl_close($ch);
        
        return $response;
    }
}
