<?php
/**
 * 汇付收银台驱动（统一收银台 / 托管支付）
 *
 * 与聚合支付驱动（storage/Huifu.php，走 /v3/trade/payment/*）并列，作为
 * pay_wechat_channel 的另一个可选值（huifuCashier），二者二选一：
 *
 *   outside_coin["100"] = "微信_APP|pay_wechat_channel"      ← 保持 coin_id=100 不变
 *     ├─ pay_wechat_channel = huifu        → Huifu        （聚合支付·T_APP 原生调起）
 *     └─ pay_wechat_channel = huifuCashier → HuifuCashier （收银台·打开托管页面支付）
 *
 * 接口族：/v2/trade/hosting/payment/*（预下单 / 查单 / 退款 / 退款查询 / 关单）
 * 签名与信封：与聚合支付完全一致，直接复用 HuifuService::request()
 *
 * 配置共用：本组凭证与渠道参数留空时，自动继承 huifu 组（见 SHARED_FIELDS），
 *          故运营只需维护一套凭证，切换仅改 pay_wechat_channel 单选。
 *
 * @date 2026/10/15
 */

namespace app\common\service\pay\storage;

use app\common\exceptions\PayException;
use app\common\model\pay\PayRefundRecord;
use app\common\service\huifu\HuifuService;
use support\Log;

class HuifuCashier extends Huifu
{
    /** 收银台异步通知路径（覆盖父类常量，供 buildNotifyUrl 拼装） */
    const NOTIFY_PATH = '/pay/notify/huifu-cashier';

    /** 预下单类型：3 = 微信小程序预下单（/v2/trade/hosting/payment/preorder 的 Wx 场景） */
    const PRE_ORDER_TYPE_WX_MINI = '3';

    /** 默认预下单类型：3 = 微信预下单模式 */
    const DEFAULT_PRE_ORDER_TYPE = self::PRE_ORDER_TYPE_WX_MINI;

    /**
     * 默认是否生成 scheme_code（miniapp_data.need_scheme）
     * Y：适用于 App / 短信 / H5 / 邮件 / 外部网页 / 微信内 拉起汇付小程序
     * N：适用于汇付微信插件支付
     */
    const DEFAULT_NEED_SCHEME = 'Y';

    /**
     * 可从 huifu 组继承的共用配置（凭证 + 渠道参数）
     * 说明：notifyUrl / returnUrl 等"路由类"字段不继承，避免收银台通知误发到聚合支付回调地址。
     */
    const SHARED_FIELDS = [
        'sysId',
        'productId',
        'huifuId',
        'merchantPrivateKey',
        'publicKey',
        'gateway',
        'signType',
        'checkResponseSign',
        'wechatChannelNo',
        'wechatPayScene',
        'alipayChannelNo',
        'alipayPayScene',
    ];

    /** 本次初始化中实际继承自 huifu 组的字段（仅用于日志留痕） */
    protected array $inheritedFields = [];

    /**
     * 初始化：本组配置 + 继承 huifu 组共用配置
     */
    public function initialization(array $config = []): void
    {
        if (!empty($config)) {
            $this->config = $config;
        }
        $default = config('pay.huifuCashier', []);
        $cashierConfig = array_merge((array)$default, (array)$this->config);

        // 配置共用：共用字段留空时回退到 huifu 组，实现"一套凭证两处使用"
        $shared = [];
        foreach ((array)sysConfig('huifu') as $key => $value) {
            $shared[str_replace('huifu_', '', (string)$key)] = $value;
        }
        $cashierConfig = $this->mergeSharedConfig($cashierConfig, $shared);

        // 收银台专用默认值
        if (empty($cashierConfig['preOrderType'])) {
            $cashierConfig['preOrderType'] = self::DEFAULT_PRE_ORDER_TYPE;
        }
        // 通知地址不可继承（父类的 notifyUrl 指向聚合支付回调），留空时按本通道路由自动拼装
        if (empty($cashierConfig['notifyUrl'])) {
            unset($cashierConfig['notifyUrl']);
        }

        $this->config = $cashierConfig;
        $this->service = new HuifuService($cashierConfig);

        Log::info('HuifuCashier 驱动初始化', [
            'sys_id'         => $cashierConfig['sysId'] ?? '',
            'pre_order_type' => $cashierConfig['preOrderType'],
            'inherited'      => $this->inheritedFields,
        ]);
    }

    /**
     * 合并共用配置：留空（未配置 / 空串）的共用字段回退为 huifu 组同名值
     *
     * @param array $cashierConfig 本组配置
     * @param array $shared huifu 组配置（键已剥离 huifu_ 前缀）
     * @return array 合并后的配置
     */
    protected function mergeSharedConfig(array $cashierConfig, array $shared): array
    {
        $this->inheritedFields = [];
        foreach (self::SHARED_FIELDS as $field) {
            $isEmpty = !array_key_exists($field, $cashierConfig)
                || $cashierConfig[$field] === ''
                || $cashierConfig[$field] === null;
            if ($isEmpty && !empty($shared[$field])) {
                $cashierConfig[$field] = $shared[$field];
                $this->inheritedFields[] = $field;
            }
        }
        return $cashierConfig;
    }

    // ============================================================
    //  下单
    // ============================================================

    /**
     * 收银台预下单
     *
     * @param string $outTradeNo 商户订单号（= paycode）
     * @param string $totalFee 金额（元）
     * @param string $attach 附加数据（本项目为 frontUrl，收银台模式下用作回跳兜底）
     * @param string $body 订单描述
     * @param array $options 其他参数
     * @return array 前端调起参数（含 pay_type=huifuCashier / jump_url / pay_info）
     * @throws PayException
     */
    public function create(string $outTradeNo, string $totalFee, string $attach, string $body, array $options = []): array
    {
        $clientIp = $this->clientIp();
        $reqDate = date('Ymd');
        $preOrderType = (string)($this->config['preOrderType'] ?? self::DEFAULT_PRE_ORDER_TYPE);

        $data = [
            'req_date'       => $reqDate,
            'req_seq_id'     => $outTradeNo,
            'huifu_id'       => (string)($this->config['huifuId'] ?? ''),
            'pre_order_type' => $preOrderType,
            'trans_amt'      => number_format((float)$totalFee, 2, '.', ''),
            'goods_desc'     => $this->limitText($body !== '' ? $body : '订单支付', 60),
            'notify_url'     => $this->buildNotifyUrl(),
        ];

        // 统一收银台扩展参数（project_id / callback_url / request_type 等，后台以 JSON 配置）
        $hostingData = $this->buildHostingData($attach);
        if ($hostingData !== []) {
            $data['hosting_data'] = json_encode($hostingData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } else {
            Log::warning('汇付收银台未配置 hosting_data（如 project_id / callback_url），如汇付侧要求必传请在通道配置中补充');
        }

        // 微信小程序预下单（pre_order_type=3）必须上送 miniapp_data，
        // 否则汇付返回 10000000「统一收银台微信小程序预下单需传入miniapp_data」
        if ($preOrderType === self::PRE_ORDER_TYPE_WX_MINI) {
            $data['miniapp_data'] = json_encode(
                $this->buildMiniappData($outTradeNo),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }

        // 风控 IP：仅在取到合法公网 IP 时上送
        if ($clientIp !== '') {
            $data['risk_check_data'] = json_encode(
                ['ip_addr' => $clientIp],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }

        // 渠道号与场景类型（与聚合支付共用后台配置）
        $data = array_merge($data, $this->getService()->channelParams('T_APP'));

        $result = $this->getService()->hostingPreorder($data);

        // pre_order_type=3（微信预下单模式）的实际返回形态为：
        //   pre_order_id + miniapp_data（JSON 字符串，含 scheme_code 等微信小程序调起参数）
        // 另有少数场景返回 http(s) 收银台地址（jump_url / pay_info）。
        // 统一归一化为「调起方式 + 调起参数」，避免前端按字段猜测。
        $payInfo = $result['pay_info'] ?? '';
        $invoke = $this->normalizeInvokeParams($result, $payInfo);

        Log::info('HuifuCashier 预下单成功', [
            'out_trade_no'   => $outTradeNo,
            'pre_order_type' => $preOrderType,
            'amount'         => $data['trans_amt'],
            'pre_order_id'   => (string)($result['pre_order_id'] ?? ''),
            'hf_seq_id'      => $result['hf_seq_id'] ?? '',
            'invoke_type'    => $invoke['invoke_type'],
        ]);

        return [
            'order_sn'       => $outTradeNo,
            'pay_amount'     => $data['trans_amt'],
            'paycode'        => $outTradeNo,
            'identifier'     => $outTradeNo,
            'pay_type'       => 'huifuCashier',
            'pre_order_type' => $preOrderType,
            'pre_order_id'   => (string)($result['pre_order_id'] ?? ''),
            'trade_no'       => (string)($result['hf_seq_id'] ?? ''),
            'party_order_id' => (string)($result['party_order_id'] ?? ''),
            'req_date'       => $reqDate,
            'pay_data'       => $invoke,
            // 原始调起串兜底：优先 miniapp_data 原文，其次 pay_info
            'pay_info'       => $invoke['raw'] !== ''
                ? $invoke['raw']
                : (is_string($payInfo) ? $payInfo : ''),
            // 兼容既有前端字段（小程序场景为 weixin:// scheme）
            'pay_url'        => $invoke['scheme_code'] !== '' ? $invoke['scheme_code'] : $invoke['jump_url'],
            'pay_qr'         => '',
        ];
    }

    // ============================================================
    //  退款
    // ============================================================

    /**
     * 收银台退款（htRefund）
     *
     * 与聚合支付的差异：金额字段为 ord_amt；必带 org_req_date；
     * 线上交易退款还需 risk_check_data 与 terminal_device_data（后台配置）。
     */
    public function refund(string $outTradeNo, array $options = []): array
    {
        $refundOrderNo = (string)($options['refundOrderNo'] ?? '');
        if ($refundOrderNo === '') {
            throw new PayException('汇付收银台退款：商户退款单号不能为空');
        }
        $refundAmt = (string)($options['refundAmount'] ?? '');
        if ($refundAmt === '') {
            throw new PayException('汇付收银台退款：退款金额不能为空');
        }

        $payRecordInfo = $options['payRecordInfo'] ?? [];
        $data = [
            'req_date'     => date('Ymd'),
            'req_seq_id'   => $refundOrderNo,
            'huifu_id'     => (string)($this->config['huifuId'] ?? ''),
            'ord_amt'      => number_format((float)$refundAmt, 2, '.', ''),
            'org_req_date' => $this->resolveReqDate($outTradeNo, $payRecordInfo),
        ];

        $hfSeqId = $this->extractHfSeqId($payRecordInfo);
        if ($hfSeqId !== '') {
            $data['org_hf_seq_id'] = $hfSeqId;
        } else {
            $data['org_req_seq_id'] = $outTradeNo;
        }

        // 线上交易退款必填项（jsonObject 字符串），由后台配置
        $riskData = trim((string)($this->config['refundRiskData'] ?? ''));
        $deviceData = trim((string)($this->config['refundDeviceData'] ?? ''));
        if ($riskData !== '') {
            $data['risk_check_data'] = $riskData;
        }
        if ($deviceData !== '') {
            $data['terminal_device_data'] = $deviceData;
        }
        if ($riskData === '' || $deviceData === '') {
            Log::warning('汇付收银台退款未完整配置线上退款必填项（risk_check_data / terminal_device_data），如被汇付拒绝请在通道配置中补充');
        }

        $result = $this->getService()->hostingRefund($data);

        Log::info('HuifuCashier 退款成功', [
            'out_trade_no' => $outTradeNo,
            'refund_no'    => $refundOrderNo,
            'amount'       => $data['ord_amt'],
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
                'req_seq_id'     => $this->getService()->newRequestId('CRQ'),
                'huifu_id'       => (string)($this->config['huifuId'] ?? ''),
                'org_req_seq_id' => $outRefundNo,
                'org_req_date'   => $outTradeNo !== '' ? $this->resolveReqDate($outTradeNo) : date('Ymd'),
            ];
            $result = $this->getService()->hostingRefundQuery($data);

            $transStat = (string)($result['trans_stat'] ?? '');
            return [
                'refund_id'     => (string)($result['hf_seq_id'] ?? ''),
                'out_refund_no' => $outRefundNo,
                'status'        => $this->convertRefundStatus($transStat),
                'refund_status' => $transStat,
                'amount'        => (string)($result['ord_amt'] ?? ($result['refund_amt'] ?? '0')),
                'success_time'  => trim((string)($result['trans_date'] ?? '') . ' ' . (string)($result['trans_time'] ?? '')),
            ];
        } catch (\Throwable $e) {
            Log::error('HuifuCashier 退款查询失败', ['out_refund_no' => $outRefundNo, 'error' => $e->getMessage()]);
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
        $payRecordInfo = $options['payRecordInfo'] ?? [];
        if (empty($payRecordInfo)) {
            $record = $this->getRecordByPaycode($outTradeNo);
            $payRecordInfo = $record ? $record->toArray() : [];
        }

        $data = [
            'req_date'       => date('Ymd'),
            'req_seq_id'     => $this->getService()->newRequestId('CQ'),
            'huifu_id'       => (string)($this->config['huifuId'] ?? ''),
            'org_req_date'   => $this->resolveReqDate($outTradeNo, $payRecordInfo),
            'org_req_seq_id' => $outTradeNo,
        ];

        $result = $this->getService()->hostingQuery($data);
        $transStat = (string)($result['trans_stat'] ?? '');

        return [
            'trade_no'     => (string)($result['hf_seq_id'] ?? ''),
            'out_trade_no' => (string)($result['org_req_seq_id'] ?? $outTradeNo),
            'total_amount' => (string)($result['trans_amt'] ?? '0'),
            'trade_status' => $transStat,
            'status'       => $this->convertStatus($transStat),
            'pay_time'     => trim((string)($result['trans_date'] ?? '') . ' ' . (string)($result['trans_time'] ?? '')),
        ];
    }

    public function close(string $outTradeNo, array $options = []): array
    {
        $data = [
            'req_date'       => date('Ymd'),
            'req_seq_id'     => $this->getService()->newRequestId('CC'),
            'huifu_id'       => (string)($this->config['huifuId'] ?? ''),
            'org_req_date'   => $this->resolveReqDate($outTradeNo),
            'org_req_seq_id' => $outTradeNo,
        ];

        $this->getService()->hostingClose($data);

        Log::info('HuifuCashier 关单成功', ['out_trade_no' => $outTradeNo]);

        return [
            'success'      => true,
            'out_trade_no' => $outTradeNo,
        ];
    }

    // ============================================================
    //  内部方法
    // ============================================================

    /**
     * 解析后台配置的收银台扩展参数 hosting_data（JSON）
     *
     * @param string $attach 前端回跳地址（frontUrl），配置未提供 callback_url 时作为兜底
     * @return array
     * @throws PayException
     */
    protected function buildHostingData(string $attach = ''): array
    {
        $raw = trim((string)($this->config['hostingData'] ?? ''));
        $data = [];
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new PayException('汇付收银台 hosting_data 配置不是合法 JSON，请检查后台「收银台扩展参数」');
            }
            $data = $decoded;
        }

        // 回跳地址：配置优先，其次使用订单的 frontUrl
        if (empty($data['callback_url']) && $attach !== '' && stripos($attach, 'http') === 0) {
            $data['callback_url'] = $attach;
        }

        return $data;
    }

    /**
     * 构造微信小程序扩展参数 miniapp_data（pre_order_type=3 时必传）
     *
     * 官方字段（JSON 字符串，最长 2000）：
     *   - need_scheme  String(1)  必填：Y=App/短信/H5/邮件/外部网页/微信内 拉起汇付小程序；N=汇付微信插件支付
     *   - seq_id       String(64) 选填：应用 ID；不传默认使用斗拱收银台唤起支付；自有渠道可通过控台获取
     *   - private_info String(255)选填：原样回传到异步通知与主动查询的 remark
     *
     * 默认值：need_scheme=Y（本项目由 APP 拉起）；private_info 未配置时回填支付流水号，便于对账。
     *
     * @param string $outTradeNo 支付流水号（paycode）
     * @return array
     * @throws PayException
     */
    protected function buildMiniappData(string $outTradeNo): array
    {
        $raw = trim((string)($this->config['miniappData'] ?? ''));
        $data = [];
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new PayException('汇付收银台 miniapp_data 配置不是合法 JSON，请检查后台「小程序扩展参数」');
            }
            $data = $decoded;
        }

        if (empty($data['need_scheme'])) {
            $data['need_scheme'] = self::DEFAULT_NEED_SCHEME;
        }
        if (empty($data['private_info'])) {
            $data['private_info'] = $outTradeNo;
        }

        return $data;
    }

    /**
     * 归一化收银台调起参数
     *
     * 汇付官方口径（pre_order_type=3，微信小程序预下单）：
     *   - App 跳转微信支付：需接入微信 OpenSDK，把返回的 miniapp_data.path 拼成
     *     `pages/cashier/cashier?p={pre_order_id}&s=app`，配合 gh_id（小程序原始 ID）拉起小程序；
     *   - 外部浏览器 H5 跳转微信支付：直接访问返回的 miniapp_data.scheme_code
     *     （H5 跳转微信支付后不支持跳回原浏览器）。
     *
     * 因此两类参数全部回传，由前端按自身形态选用，后端不替前端猜测：
     *   invoke_type = 'miniapp' → 小程序托管收银台（APP 用 gh_id + app_path；H5 用 scheme_code）
     *   invoke_type = 'url'     → H5 收银台地址（webview 打开）
     *   invoke_type = ''        → 未识别，前端应提示重试
     *
     * 注：官方同步返回 miniapp_data 的稳定子字段只有 gh_id / path / scheme_code；
     *     appid / need_scheme / private_info / seq_id 属"示例可见"字段，此处一并兼容读取，
     *     但前端不要把后四者当作强依赖。
     *
     * @param array $result 汇付业务响应
     * @param mixed $payInfo 原始 pay_info
     * @return array
     */
    protected function normalizeInvokeParams(array $result, $payInfo): array
    {
        $params = [
            'invoke_type'  => '',
            'scheme_code'  => '',
            'jump_url'     => '',
            'gh_id'        => '',
            'path'         => '',
            'app_path'     => '',
            'appid'        => '',
            'private_info' => '',
            'seq_id'       => '',
            'raw'          => '',
        ];

        // 1) 微信小程序调起参数（pre_order_type=3 的主力形态）
        $rawMiniapp = $result['miniapp_data'] ?? null;
        $miniapp = $this->decodeJsonField($rawMiniapp);
        if ($miniapp !== []) {
            $params['scheme_code']  = $this->pickKey($miniapp, ['scheme_code', 'schemeCode']);
            $params['gh_id']        = $this->pickKey($miniapp, ['gh_id', 'ghId']);
            $params['path']         = $this->pickKey($miniapp, ['path', 'page_path']);
            $params['appid']        = $this->pickKey($miniapp, ['appid', 'appId', 'app_id']);
            $params['private_info'] = $this->pickKey($miniapp, ['private_info', 'privateInfo']);
            $params['seq_id']       = $this->pickKey($miniapp, ['seq_id', 'seqId']);
            $params['raw']          = is_string($rawMiniapp)
                ? $rawMiniapp
                : (string)json_encode($miniapp, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        // APP 拉起小程序所需路径：pages/cashier/cashier?p={pre_order_id}&s=app
        $preOrderId = (string)($result['pre_order_id'] ?? '');
        if ($params['path'] !== '') {
            $params['app_path'] = $params['path']
                . (strpos($params['path'], '?') === false ? '?' : '&')
                . http_build_query(['p' => $preOrderId, 's' => 'app']);
        }

        // 2) H5 收银台地址（仅接受 http/https，避免把非 URL 值当成跳转地址）
        $jumpUrl = '';
        foreach (['jump_url', 'jumpUrl', 'cashier_url', 'pay_url', 'url'] as $key) {
            if (is_string($result[$key] ?? null) && stripos(ltrim((string)$result[$key]), 'http') === 0) {
                $jumpUrl = trim((string)$result[$key]);
                break;
            }
        }
        if ($jumpUrl === '' && is_string($payInfo) && stripos(ltrim($payInfo), 'http') === 0) {
            $jumpUrl = trim($payInfo);
        }
        $params['jump_url'] = $jumpUrl;

        $hasMiniapp = $params['scheme_code'] !== '' || $params['gh_id'] !== '' || $params['path'] !== '';
        if ($hasMiniapp) {
            $params['invoke_type'] = 'miniapp';
        } elseif ($jumpUrl !== '') {
            $params['invoke_type'] = 'url';
        } else {
            Log::warning('汇付收银台未识别到可用调起参数（miniapp_data / jump_url）', [
                'result_keys' => array_keys($result),
            ]);
        }

        // pay_info 兜底原始串
        if ($params['raw'] === '' && is_array($payInfo)) {
            $params['raw'] = (string)json_encode($payInfo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return $params;
    }

    /**
     * 将可能是 JSON 字符串 / 数组的字段统一解码为数组
     */
    protected function decodeJsonField($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }
}
