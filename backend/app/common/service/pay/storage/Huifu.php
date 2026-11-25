<?php
/**
 * 汇付支付驱动（斗拱 / Dougong）
 *
 * 作为可切换通道接入现有支付通道控制机制：
 *   outside_coin[coin_id] → "名称|pay_wechat_channel|pay_alipay_channel"
 *   → sysConfig('pay')[通道键] = 'huifu'
 *   → PayService::getPayInstance('huifu') 实例化本驱动
 *
 * 支持交易类型（本期）：
 *   - 100 微信 + platform=0（APP）      → T_APP（微信 APP 支付）
 *   - 100 微信 + platform=1/2（小程序） → T_MINIAPP（微信小程序支付）
 *   - 101 支付宝（任意端）              → A_JSAPI（支付宝 JS）
 *
 * 前端调起契约：归一化（pay_data）+ 原始（pay_info）并存，前端按 trade_type 分支调起。
 *
 * @date 2026/09/29
 */

namespace app\common\service\pay\storage;

use app\common\exceptions\PayException;
use app\common\interfaces\PayInterface;
use app\common\model\pay\PayRecord;
use app\common\model\pay\PayRefundRecord;
use app\common\service\huifu\HuifuService;
use app\common\service\pay\BasePay;
use app\common\service\pay\PayBusiness;
use support\Container;
use support\Log;
use support\Redis;

class Huifu extends BasePay implements PayInterface
{
    /** 汇付通道默认通知路径 */
    const NOTIFY_PATH = '/pay/notify/huifu';

    /** 支付方式 → 汇付交易类型（按 coin_id） */
    const PAYMENT_TRADE_MAP = [
        100 => HuifuService::TRADE_TYPE_MINIAPP, // 微信：默认小程序，APP 端会覆盖为 T_APP
        101 => HuifuService::TRADE_TYPE_ALIPAY_JS, // 支付宝：JS
    ];

    protected ?HuifuService $service = null;

    public function initialization(array $config = []): void
    {
        if (!empty($config)) {
            $this->config = $config;
        }
        $default = config('pay.huifu', []);
        $finalConfig = array_merge((array)$default, (array)$this->config);
        $this->service = new HuifuService($finalConfig);

        Log::info('Huifu 驱动初始化', [
            'sys_id'  => $finalConfig['sysId'] ?? '',
            'gateway' => $finalConfig['gateway'] ?? HuifuService::GATEWAY_PROD,
        ]);
    }

    protected function getService(): HuifuService
    {
        if ($this->service === null) {
            $this->initialization($this->config);
        }
        return $this->service;
    }

    // ============================================================
    //  下单
    // ============================================================

    /**
     * 创建汇付支付订单
     *
     * @param string $outTradeNo 商户订单号（= paycode）
     * @param string $totalFee 支付金额（元）
     * @param string $attach 附加数据（本项目透传 frontUrl）
     * @param string $body 订单描述
     * @param array $options 其他参数（openid / other 原始 params）
     * @return array 前端调起参数（含 pay_type / trade_type / pay_data / pay_info / paycode）
     * @throws PayException
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = []): array
    {
        $coinId = $this->resolveCoinId();
        $platform = $this->resolvePlatform();
        $tradeType = $this->resolveTradeType($coinId, $platform);
        $clientIp = $this->clientIp();
        $reqDate = date('Ymd');
        $goodsDesc = $this->limitText($body !== '' ? $body : '订单支付', 60);

        $data = [
            'req_date'        => $reqDate,
            'req_seq_id'      => $outTradeNo,
            'huifu_id'        => (string)($this->config['huifuId'] ?? ''),
            'trade_type'      => $tradeType,
            'trans_amt'       => number_format((float)$totalFee, 2, '.', ''),
            'goods_desc'      => $goodsDesc,
            'notify_url'      => $this->buildNotifyUrl(),
        ];

        // 风控 IP 仅在取到合法公网 IP 时上送：经本机反向代理时可能取到 [::1]/内网地址，
        // 非法值会被汇付判为异常且无风控意义。
        if ($clientIp !== '') {
            $data['risk_check_data'] = json_encode(
                ['ip_addr' => $clientIp],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        } else {
            Log::warning('汇付下单未上送风控IP：未取到合法公网客户端IP，请检查反向代理真实IP透传（X-Forwarded-For）配置');
        }

        if (strpos($tradeType, 'T_') === 0) {
            $data['wx_data'] = json_encode(
                $this->buildWxData($tradeType, $options, $clientIp),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        } elseif (strpos($tradeType, 'A_') === 0) {
            $data['alipay_data'] = json_encode(
                $this->buildAlipayData($body, $options),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }

        // 服务商要求：channel_no 与 pay_scene 需配合使用，按渠道在后台配置（留空则不上送）
        $data = array_merge($data, $this->getService()->channelParams($tradeType));

        $result = $this->getService()->jspay($data);

        $payInfo = $result['pay_info'] ?? '';
        $payData = $this->normalizePayData($tradeType, $payInfo, $result);

        Log::info('Huifu 创建订单成功', [
            'out_trade_no' => $outTradeNo,
            'trade_type'   => $tradeType,
            'amount'       => $data['trans_amt'],
            'hf_seq_id'    => $result['hf_seq_id'] ?? '',
        ]);

        return [
            'order_sn'   => $outTradeNo,
            'pay_amount' => $data['trans_amt'],
            'paycode'    => $outTradeNo,
            'identifier' => $outTradeNo,
            'pay_type'   => 'huifu',
            'trade_type' => $tradeType,
            'trade_no'   => (string)($result['hf_seq_id'] ?? ''),
            'req_date'   => $reqDate,
            'pay_data'   => $payData,
            // pay_info 归一化：字符串原样返回；数组序列化；其它（null 等）一律回退空串。
            // 注意不能写成 json_encode($payInfo ?? '')：json_encode('') 结果是被引号包裹的 '""'，
            // 会让前端拿到"非空但无意义"的 pay_info。
            'pay_info'   => is_string($payInfo)
                ? $payInfo
                : (is_array($payInfo)
                    ? (string)json_encode($payInfo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                    : ''),
            // 兼容既有前端字段（无扫码/跳转场景时为空串）
            'pay_url'    => (string)($payData['jump_url'] ?? ''),
            'pay_qr'     => '',
        ];
    }

    // ============================================================
    //  退款
    // ============================================================

    public function refund(string $outTradeNo, array $options = []): array
    {
        $refundOrderNo = (string)($options['refundOrderNo'] ?? '');
        if ($refundOrderNo === '') {
            throw new PayException('汇付退款：商户退款单号不能为空');
        }
        $refundAmt = (string)($options['refundAmount'] ?? '');
        if ($refundAmt === '') {
            throw new PayException('汇付退款：退款金额不能为空');
        }

        $data = [
            'req_date'    => date('Ymd'),
            'req_seq_id'  => $refundOrderNo,
            'huifu_id'    => (string)($this->config['huifuId'] ?? ''),
            'refund_amt'  => number_format((float)$refundAmt, 2, '.', ''),
        ];

        $hfSeqId = $this->extractHfSeqId($options['payRecordInfo'] ?? []);
        if ($hfSeqId !== '') {
            $data['org_hf_seq_id'] = $hfSeqId;
        } else {
            $data['org_req_seq_id'] = $outTradeNo;
            $data['org_req_date'] = $this->resolveReqDate($outTradeNo);
        }

        $result = $this->getService()->refund($data);

        Log::info('Huifu 退款成功', [
            'out_trade_no' => $outTradeNo,
            'refund_no'    => $refundOrderNo,
            'amount'       => $data['refund_amt'],
        ]);

        return [
            'refund_id'     => (string)($result['hf_seq_id'] ?? ''),
            'out_refund_no' => $refundOrderNo,
        ];
    }

    public function refundQuery(string $outRefundNo): array
    {
        $outTradeNo = '';
        $refundRecord = (new PayRefundRecord())->where('out_refund_no', $outRefundNo)->find();
        if (!empty($refundRecord)) {
            $outTradeNo = (string)($refundRecord['out_trade_no'] ?? '');
        }

        try {
            $data = [
                'req_date'       => date('Ymd'),
                'req_seq_id'     => $this->getService()->newRequestId('RQ'),
                'huifu_id'       => (string)($this->config['huifuId'] ?? ''),
                'org_req_seq_id' => $outRefundNo,
                'org_req_date'   => $outTradeNo !== '' ? $this->resolveReqDate($outTradeNo) : date('Ymd'),
            ];
            $result = $this->getService()->refundQuery($data);

            // status 与 PayInterface 契约及 ReturnService 对账口径保持一致（字符串）
            $transStat = (string)($result['trans_stat'] ?? '');
            return [
                'refund_id'     => (string)($result['hf_seq_id'] ?? ''),
                'out_refund_no' => $outRefundNo,
                'status'        => $this->convertRefundStatus($transStat),
                'refund_status' => $transStat,
                'amount'        => (string)($result['refund_amt'] ?? '0'),
                'success_time'  => trim((string)($result['trans_date'] ?? '') . ' ' . (string)($result['trans_time'] ?? '')),
            ];
        } catch (\Throwable $e) {
            Log::error('Huifu 退款查询失败', ['out_refund_no' => $outRefundNo, 'error' => $e->getMessage()]);
            return [
                'refund_id'     => '',
                'out_refund_no' => $outRefundNo,
                'status'        => 'QUERY_FAILED',
                'refund_status' => 'QUERY_FAILED',
                'amount'        => '0',
                'success_time'  => '',
            ];
        }
    }

    // ============================================================
    //  查询 / 关单
    // ============================================================

    public function query(string $outTradeNo, array $options = []): array
    {
        $data = [
            'req_date'   => date('Ymd'),
            'req_seq_id' => $this->getService()->newRequestId('Q'),
            'huifu_id'   => (string)($this->config['huifuId'] ?? ''),
        ];

        $payRecordInfo = $options['payRecordInfo'] ?? [];
        if (empty($payRecordInfo)) {
            $record = $this->getRecordByPaycode($outTradeNo);
            $payRecordInfo = $record ? $record->toArray() : [];
        }

        $hfSeqId = $this->extractHfSeqId($payRecordInfo);
        if ($hfSeqId !== '') {
            $data['org_hf_seq_id'] = $hfSeqId;
        } else {
            $data['org_req_seq_id'] = $outTradeNo;
            $data['org_req_date'] = $this->resolveReqDate($outTradeNo, $payRecordInfo);
        }

        $result = $this->getService()->query($data);
        $transStat = (string)($result['trans_stat'] ?? '');

        return [
            'trade_no'     => (string)($result['hf_seq_id'] ?? ''),
            // 响应中的 req_seq_id 是本次「查询请求」的流水号（我方新生成），
            // 原订单号应取 org_req_seq_id，兜底使用入参 $outTradeNo
            'out_trade_no' => (string)($result['org_req_seq_id'] ?? $outTradeNo),
            'total_amount' => (string)($result['trans_amt'] ?? '0'),
            'trade_status' => $transStat,
            'status'       => $this->convertStatus($transStat),
            'pay_time'     => trim((string)($result['trans_date'] ?? '') . ' ' . (string)($result['trans_time'] ?? '')),
        ];
    }

    /**
     * 主动查单并同步订单状态（支付成功后入账）
     */
    public function sync(string $outTradeNo, array $options = []): array
    {
        $result = $this->query($outTradeNo, $options);
        $transStat = (string)($result['trade_status'] ?? '');
        $this->settle($outTradeNo, $transStat, (string)($result['trade_no'] ?? ''));
        return $result;
    }

    public function close(string $outTradeNo, array $options = []): array
    {
        $data = [
            'req_date'       => date('Ymd'),
            'req_seq_id'     => $this->getService()->newRequestId('C'),
            'huifu_id'       => (string)($this->config['huifuId'] ?? ''),
            'org_req_seq_id' => $outTradeNo,
            'org_req_date'   => $this->resolveReqDate($outTradeNo),
        ];

        $this->getService()->close($data);

        Log::info('Huifu 关单成功', ['out_trade_no' => $outTradeNo]);

        return [
            'success'      => true,
            'out_trade_no' => $outTradeNo,
        ];
    }

    // ============================================================
    //  异步通知
    // ============================================================

    /**
     * 处理汇付异步通知
     *
     * @param array $params 回调参数（x-www-form-urlencoded）
     * @return string 确认应答为 RECV_ORD_ID_{req_seq_id}；入账异常返回 FAIL（由控制器转 500 触发重试）
     */
    public function handleNotify(array $params = []): string
    {
        $service = $this->getService();
        if (empty($params)) {
            $params = (array)request()->post();
        }

        $orderNo = '';
        $lockKey = '';
        $lockToken = '';
        $lockAcquired = false;

        try {
            $parsed = $service->parseNotify($params);
            $notifyData = $parsed['data'];
            $orderNo = (string)($notifyData['req_seq_id'] ?? '');

            if (empty($orderNo)) {
                // 无法定位业务单：返回非确认应答（控制器转 500），触发汇付重试并留下 error 级线索，
                // 避免"直接 ACK 导致通知静默丢失"
                Log::error('汇付回调缺少订单号，返回非确认应答', [
                    'resp_code' => $parsed['resp_code'],
                    'resp_desc' => $parsed['resp_desc'],
                ]);
                return 'FAIL';
            }

            // 验签失败：不处理业务，仅记录并应答（避免汇付无限重试）
            if (!$parsed['verified']) {
                return $service->buildNotifyResponse($orderNo);
            }

            // 幂等保护：同一订单并发回调串行化
            $lockKey = 'huifu:notify:lock:' . $orderNo;
            $lockToken = uniqid('', true);
            if (Redis::setNx($lockKey, $lockToken)) {
                Redis::expire($lockKey, 300);
                $lockAcquired = true;
            } else {
                Log::info('汇付回调并发锁冲突，忽略本次处理', ['order_no' => $orderNo]);
                return $service->buildNotifyResponse($orderNo);
            }

            $transStat = (string)($notifyData['trans_stat'] ?? '');
            $hfSeqId = (string)($notifyData['hf_seq_id'] ?? ($notifyData['trans_seq_id'] ?? ''));

            // 支付成功：金额一致性复核，不一致时不入账
            if ($transStat === 'S' && !$this->amountMatched($orderNo, $notifyData)) {
                Log::error('汇付回调金额不一致，已拒绝入账', [
                    'order_no'    => $orderNo,
                    'notify_amt'  => $notifyData['trans_amt'] ?? '',
                ]);
                return $service->buildNotifyResponse($orderNo);
            }

            $ok = $this->settle($orderNo, $transStat, $hfSeqId);
            if (!$ok) {
                // 入账过程异常（如数据库抖动）：返回非确认应答，由汇付按机制重试
                Log::error('汇付回调入账失败，等待汇付重试', ['order_no' => $orderNo, 'trans_stat' => $transStat]);
                return 'FAIL';
            }

            return $service->buildNotifyResponse($orderNo);
        } catch (\Throwable $e) {
            Log::error('汇付回调处理失败', ['order_no' => $orderNo, 'error' => $e->getMessage()]);
            return $service->buildNotifyResponse($orderNo);
        } finally {
            if ($lockAcquired && $lockKey !== '' && Redis::get($lockKey) === $lockToken) {
                Redis::del($lockKey);
            }
        }
    }

    // ============================================================
    //  内部方法
    // ============================================================

    /**
     * 按交易状态入账（幂等）
     */
    protected function settle(string $paycode, string $transStat, string $hfSeqId): bool
    {
        try {
            /** @var \app\common\service\pay\PayService $payService */
            $payService = Container::get(\app\common\service\pay\PayService::class);
            // 复用本次回调已加载的记录（getRecordByPaycode 带实例级缓存），避免同一次回调重复查库
            $record = $this->getRecordByPaycode($paycode);
            if (empty($record)) {
                Log::warning('汇付结算：系统查无订单信息', ['paycode' => $paycode]);
                // 订单不存在属终态异常（如其它库单号），无需重试
                return true;
            }

            $business = $payService->getPayBusiness($record);
            if ($business->isSuccess() || $business->isCannel()) {
                return true;
            }

            if ($transStat === 'S') {
                if ($hfSeqId !== '') {
                    $business->setTransactionId($hfSeqId);
                }
                return $business->success() !== false;
            }
            if ($transStat === 'F') {
                if ((int)$record['status'] === PayBusiness::TRADE_ING) {
                    return $business->cancel() !== false;
                }
                return true;
            }
            // P（处理中）不处理，等待终态通知
            return true;
        } catch (\Throwable $e) {
            Log::error('汇付结算异常', ['paycode' => $paycode, 'error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 回调金额与本地「本次支付腿实付金额」一致性校验
     */
    protected function amountMatched(string $paycode, array $notifyData): bool
    {
        $notifyAmt = (float)($notifyData['trans_amt'] ?? 0);
        if ($notifyAmt <= 0) {
            return false;
        }

        $record = $this->getRecordByPaycode($paycode);
        if (empty($record)) {
            return false;
        }

        // 金额基准必须以「本次支付腿」的实付金额（pay_record.finish）为准：
        // 组合支付/多腿支付时 order_info.pay_amount 是订单总额，与单腿回调金额不等，
        // 会把合法回调判为金额不一致而拒绝入账（且已 ACK，汇付不再重试）。
        $localAmt = (float)$record['finish'];
        if ($localAmt <= 0) {
            // 兜底：记录无实付金额时回退订单金额（含礼包分期 stage_amount）
            $orderInfo = json_decode((string)$record['order_info'], true) ?: [];
            $localAmt = (float)($orderInfo['stage_amount'] ?? $orderInfo['pay_amount'] ?? 0);
        }
        return $localAmt > 0 && abs($localAmt - $notifyAmt) < 0.01;
    }

    /**
     * 解析支付方式（coin_id）
     */
    protected function resolveCoinId(): int
    {
        if (is_array($this->payPayment)) {
            return (int)($this->payPayment['coin_id'] ?? 0);
        }
        return (int)$this->payPayment;
    }

    /**
     * 解析客户端平台：0=APP、1=小程序/公众号、2=H5
     */
    protected function resolvePlatform(): int
    {
        try {
            $platform = request()->platform ?? null;
        } catch (\Throwable $e) {
            $platform = null;
        }
        if (!is_numeric($platform)) {
            $map = ['app' => 0, 'mpapp' => 1, 'wxapp' => 1, 'mini' => 1, 'h5' => 2];
            return $map[(string)$platform] ?? 1;
        }
        return (int)$platform;
    }

    /**
     * 解析交易类型
     * @throws PayException
     */
    protected function resolveTradeType(int $coinId, int $platform): string
    {
        if ($coinId === 100) {
            return $platform === 0 ? HuifuService::TRADE_TYPE_APP : HuifuService::TRADE_TYPE_MINIAPP;
        }
        if ($coinId === 101) {
            return HuifuService::TRADE_TYPE_ALIPAY_JS;
        }
        $fallback = self::PAYMENT_TRADE_MAP[$coinId] ?? '';
        if ($fallback === '') {
            throw new PayException('汇付通道暂不支持该支付方式：' . $coinId);
        }
        return $fallback;
    }

    /**
     * 组装 wx_data
     */
    protected function buildWxData(string $tradeType, array $options, string $clientIp): array
    {
        $wx = [
            'device_info' => '4',
        ];
        // 仅上送合法公网 IP：环回/内网地址会被微信或汇付判为非法参数
        if ($clientIp !== '') {
            $wx['spbill_create_ip'] = $clientIp;
        }

        if ($tradeType === HuifuService::TRADE_TYPE_APP) {
            $subAppid = (string)($this->config['wxAppSubAppid'] ?? '');
            if ($subAppid === '') {
                $subAppid = (string)($this->config['wxSubAppid'] ?? '');
            }
            if ($subAppid !== '') {
                $wx['sub_appid'] = $subAppid;
            }
            return $wx;
        }

        // T_MINIAPP（及预留 T_JSAPI）
        $subAppid = (string)($this->config['wxSubAppid'] ?? '');
        if ($subAppid !== '') {
            $wx['sub_appid'] = $subAppid;
        }
        $openid = $this->optionValue($options, 'openid');
        if ($openid === '') {
            throw new PayException('汇付微信小程序支付缺少 openid，请在支付提交 params 中传入');
        }
        $wx['sub_openid'] = $openid;

        return $wx;
    }

    /**
     * 组装 alipay_data
     */
    protected function buildAlipayData(string $body, array $options): array
    {
        $ali = [
            'subject' => $this->limitText($body !== '' ? $body : '订单支付', 128),
        ];

        $buyerId = $this->optionValue($options, 'alipay_buyer_id');
        if ($buyerId === '') {
            throw new PayException('汇付支付宝JS支付缺少 buyer_id，请在支付提交 params 中传入');
        }
        $ali['buyer_id'] = $buyerId;

        $opAppId = (string)($this->config['alipayAppid'] ?? '');
        if ($opAppId !== '') {
            $ali['op_app_id'] = $opAppId;
        }

        return $ali;
    }

    /**
     * 读取 options 中的参数（兼容 options.other.* 原始 params 结构）
     */
    protected function optionValue(array $options, string $key): string
    {
        if (isset($options[$key]) && $options[$key] !== '') {
            return (string)$options[$key];
        }
        $other = $options['other'] ?? [];
        if (is_array($other) && isset($other[$key]) && $other[$key] !== '') {
            return (string)$other[$key];
        }
        return '';
    }

    /**
     * 归一化前端调起参数
     */
    protected function normalizePayData(string $tradeType, $payInfo, array $result): array
    {
        $arr = [];
        if (is_string($payInfo) && $payInfo !== '') {
            $trim = ltrim($payInfo);
            if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
                $decoded = json_decode($payInfo, true);
                if (is_array($decoded)) {
                    $arr = $decoded;
                }
            }
        } elseif (is_array($payInfo)) {
            $arr = $payInfo;
        }

        // 兜底：从返回体的其它字段取
        if (empty($arr)) {
            foreach (['miniapp_data', 'app_data', 'alipay_data'] as $key) {
                if (!empty($result[$key]) && is_array($result[$key])) {
                    $arr = $result[$key];
                    break;
                }
            }
        }

        if ($tradeType === HuifuService::TRADE_TYPE_MINIAPP || $tradeType === HuifuService::TRADE_TYPE_JSAPI) {
            $package = $this->pickKey($arr, ['package', 'packageValue', 'prepay_id', 'prepayid']);
            if ($package !== '' && strpos($package, 'prepay_id=') === false) {
                $package = 'prepay_id=' . $package;
            }
            return [
                'appId'     => $this->pickKey($arr, ['appId', 'appid', 'sub_appid']) ?: (string)($this->config['wxSubAppid'] ?? ''),
                'timeStamp' => $this->pickKey($arr, ['timeStamp', 'timestamp']),
                'nonceStr'  => $this->pickKey($arr, ['nonceStr', 'noncestr', 'nonce_str']),
                'package'   => $package,
                'signType'  => $this->pickKey($arr, ['signType', 'signtype']) ?: 'RSA',
                'paySign'   => $this->pickKey($arr, ['paySign', 'paysign', 'sign']),
            ];
        }

        if ($tradeType === HuifuService::TRADE_TYPE_APP) {
            return [
                'appid'     => $this->pickKey($arr, ['appid', 'appId', 'sub_appid']),
                'partnerid' => $this->pickKey($arr, ['partnerid', 'partnerId']),
                'prepayid'  => $this->pickKey($arr, ['prepayid', 'prepayId', 'prepay_id']),
                'package'   => $this->pickKey($arr, ['package']) ?: 'Sign=WXPay',
                'noncestr'  => $this->pickKey($arr, ['noncestr', 'nonceStr', 'nonce_str']),
                'timestamp' => $this->pickKey($arr, ['timestamp', 'timeStamp']),
                'sign'      => $this->pickKey($arr, ['sign', 'paySign']),
            ];
        }

        if ($tradeType === HuifuService::TRADE_TYPE_ALIPAY_JS) {
            $formHtml = '';
            $jumpUrl = $this->pickKey($arr, ['jump_url', 'jumpUrl', 'url', 'pay_url', 'redirect_url']);
            if ($formHtml === '' && is_string($payInfo) && stripos($payInfo, '<form') !== false) {
                $formHtml = $payInfo;
            }
            if ($formHtml === '') {
                $formHtml = $this->pickKey($arr, ['form_html', 'form', 'html']);
            }
            if ($jumpUrl === '' && is_string($payInfo) && $formHtml === '' && stripos($payInfo, 'http') === 0) {
                $jumpUrl = $payInfo;
            }
            return [
                'form_html' => $formHtml,
                'jump_url'  => $jumpUrl,
                'trade_no'  => (string)($result['hf_seq_id'] ?? ''),
            ];
        }

        return $arr;
    }

    /**
     * 宽松按键名取值（忽略大小写与常见命名差异）
     */
    protected function pickKey(array $arr, array $names): string
    {
        foreach ($names as $name) {
            foreach ($arr as $key => $value) {
                if (strcasecmp((string)$key, (string)$name) === 0 && $value !== null && $value !== '' && !is_array($value)) {
                    return (string)$value;
                }
            }
        }
        return '';
    }

    /**
     * 交易状态 → 系统状态：1=成功 2=失败 0=处理中
     */
    protected function convertStatus(string $transStat): int
    {
        return match ($transStat) {
            'S' => 1,
            'F' => 2,
            default => 0,
        };
    }

    /**
     * 退款状态 → 对账口径字符串：SUCCESS / CLOSED / PROCESSING
     */
    protected function convertRefundStatus(string $transStat): string
    {
        return match ($transStat) {
            'S' => 'SUCCESS',
            'F' => 'CLOSED',
            'P' => 'PROCESSING',
            default => 'PROCESSING',
        };
    }

    /**
     * 从支付记录 payment_info 中提取汇付全局流水号
     */
    protected function extractHfSeqId($payRecordInfo): string
    {
        if (empty($payRecordInfo)) {
            return '';
        }
        $paymentInfo = $payRecordInfo['payment_info'] ?? '';
        if (is_string($paymentInfo) && $paymentInfo !== '') {
            $decoded = json_decode($paymentInfo, true);
        } elseif (is_array($paymentInfo)) {
            $decoded = $paymentInfo;
        } else {
            $decoded = [];
        }
        if (!is_array($decoded)) {
            return '';
        }
        return (string)($decoded['transaction_id'] ?? ($decoded['hf_seq_id'] ?? ''));
    }

    /**
     * 定位原订单下单日期（yyyyMMdd）
     *
     * 本项目 paycode 由 createOrderSn() 生成（ymdHis + 6 位微秒），前 6 位即 yymmdd，
     * 可据此还原 yyyyMMdd；失败时回退 pay_record.create_time（毫秒时间戳）。
     */
    protected function resolveReqDate(string $paycode, array $payRecordInfo = []): string
    {
        if (preg_match('/^(\d{6})/', $paycode, $m)) {
            $ymd = '20' . $m[1];
            $year = (int)substr($ymd, 0, 4);
            $month = (int)substr($ymd, 4, 2);
            $day = (int)substr($ymd, 6, 2);
            if (checkdate($month, $day, $year)) {
                return $ymd;
            }
        }

        $createTime = (int)($payRecordInfo['create_time'] ?? 0);
        if ($createTime <= 0) {
            $record = $this->getRecordByPaycode($paycode);
            $createTime = $record ? (int)$record['create_time'] : 0;
        }
        if ($createTime > 0) {
            return date('Ymd', intdiv($createTime, 1000));
        }

        return date('Ymd');
    }

    /**
     * 本次请求内已加载的支付记录缓存（键为 paycode）。
     * 回调链路会先后经 amountMatched() 与 settle() 读取同一记录，
     * 缓存后同一次回调仅查库一次（驱动实例为单次调用创建，无跨请求串号风险）。
     * @var array<string, mixed>
     */
    protected array $recordCache = [];

    protected function getRecordByPaycode(string $paycode)
    {
        if (!array_key_exists($paycode, $this->recordCache)) {
            $this->recordCache[$paycode] = (new PayRecord())->where('paycode', $paycode)->find();
        }
        return $this->recordCache[$paycode];
    }

    /**
     * 通知地址：优先通道配置，其次按站点域名自动拼装
     */
    protected function buildNotifyUrl(): string
    {
        $url = trim((string)($this->config['notifyUrl'] ?? ''));
        if ($url !== '') {
            // 汇付（斗拱）建议使用 HTTPS 回调地址；非 https 仅告警，不改写运营配置
            if (stripos($url, 'https://') !== 0) {
                Log::warning('汇付异步通知地址未使用 HTTPS，建议在通道配置中改为 https 地址', ['notify_url' => $url]);
            }
            return $url;
        }
        $domain = trim((string)sysConfig('basics', 'domain'), '/');
        $alias = config('api.app_alias', 'api');
        // 使用 static:: 以支持子类（如收银台驱动）覆盖通知路由
        return $domain . '/' . $alias . static::NOTIFY_PATH;
    }

    /**
     * 客户端 IP（供汇付风控字段使用）
     *
     * 经本机反向代理时 request()->getRealIp() 可能返回环回/内网地址（如 "[::1]"），
     * 这类值传给汇付既无风控意义，也可能因格式非法被网关判为异常，因此统一清洗：
     * 去方括号 → 必须为合法 IP → 且非私有/保留地址，否则返回空串（调用方据此不上送该字段）。
     */
    protected function clientIp(): string
    {
        try {
            $ip = (string)(request()->getRealIp() ?: '');
        } catch (\Throwable $e) {
            $ip = '';
        }

        $ip = trim($ip, " \t\n\r\0\x0B[]");
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return '';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return '';
        }
        return $ip;
    }

    /**
     * 字符串截断（按字符数）
     */
    protected function limitText(string $text, int $length): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        return mb_substr($text, 0, $length);
    }
}
