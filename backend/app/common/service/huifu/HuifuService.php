<?php
/**
 * 汇付支付服务类（斗拱 / Dougong）
 *
 * 封装汇付斗拱开放平台的协议层能力：请求信封组装、RSA2 签名与验签、
 * 下单 / 查询 / 退款 / 退款查询 / 关单 调用，以及异步通知解析与应答。
 *
 * 报文约定（斗拱 v3）：
 *   POST {gateway}{path}
 *   Content-Type: application/json; charset=utf-8
 *   Body: { "sys_id": "...", "product_id": "...", "data": { ...业务参数... }, "sign": "<base64>" }
 *
 * 签名约定：
 *   - 仅对 data 层业务参数签名（不含 sys_id / product_id / sign）；
 *   - data 剔除 null 值后按 key 升序（ksort）排序；
 *   - json_encode 使用 JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE；
 *   - 使用商户 RSA 私钥做 SHA256withRSA（RSA2）签名，Base64 输出。
 *
 * 验签约定：
 *   - 同步响应：对响应体 data 重新规范化后验签；
 *   - 异步通知：对信封 resp_data 字符串原文验签（汇付公钥）。
 *
 * @date 2026/09/29
 */

namespace app\common\service\huifu;

use app\common\exceptions\PayException;
use app\common\exceptions\PayoutUncertainException;
use support\Log;

class HuifuService
{
    /** 生产网关 */
    const GATEWAY_PROD = 'https://api.huifu.com';
    /** 联调网关 */
    const GATEWAY_TEST = 'https://api.huifutest.com';

    /** 聚合支付下单（直连） */
    const PATH_JSPAY = '/v3/trade/payment/jspay';
    /** 交易查询 */
    const PATH_QUERY = '/v3/trade/payment/scanpay/query';
    /** 关单 */
    const PATH_CLOSE = '/v2/trade/payment/scanpay/close';
    /** 退款 */
    const PATH_REFUND = '/v3/trade/payment/scanpay/refund';
    /** 退款查询 */
    const PATH_REFUND_QUERY = '/v3/trade/payment/scanpay/refundquery';

    // ---------- 统一收银台（托管支付）----------
    /** 收银台预下单 */
    const PATH_HOSTING_PREORDER = '/v2/trade/hosting/payment/preorder';
    /** 收银台交易查询 */
    const PATH_HOSTING_QUERY = '/v2/trade/hosting/payment/queryorderinfo';
    /** 收银台退款（注意：金额字段为 ord_amt） */
    const PATH_HOSTING_REFUND = '/v2/trade/hosting/payment/htRefund';
    /** 收银台退款查询 */
    const PATH_HOSTING_REFUND_QUERY = '/v2/trade/hosting/payment/queryRefundInfo';
    /** 收银台关单 */
    const PATH_HOSTING_CLOSE = '/v2/trade/hosting/payment/close';

    /** 业务成功码白名单 */
    const SUCCESS_CODES = ['00000000', '00000100'];

    /** 交易类型 */
    const TRADE_TYPE_APP = 'T_APP';          // 微信 APP 支付
    const TRADE_TYPE_MINIAPP = 'T_MINIAPP';  // 微信小程序支付
    const TRADE_TYPE_JSAPI = 'T_JSAPI';      // 微信公众号支付（预留）
    const TRADE_TYPE_ALIPAY_JS = 'A_JSAPI';  // 支付宝 JS

    /**
     * 通道配置（键名由 PayService::getPayInstance 剥离 "huifu_" 前缀后传入）
     * @var array
     */
    protected array $config;

    /** 是否联调环境 */
    protected bool $isTest = false;

    /**
     * @param array $config 通道配置，缺省时自动读取 sysConfig('huifu')
     */
    public function __construct(array $config = [])
    {
        if (empty($config) || empty($config['sysId'])) {
            $config = array_merge($this->normalizeConfig(sysConfig('huifu')), $config);
        }
        $this->config = $config;
        $this->isTest = !empty($config['test']);
    }

    /**
     * 兼容直接传入未剥离前缀的配置（如 sysConfig('huifu') 原始返回）
     */
    protected function normalizeConfig(array $config): array
    {
        $result = [];
        foreach ($config as $key => $value) {
            $result[str_replace('huifu_', '', (string)$key)] = $value;
        }
        return $result;
    }

    // ============================================================
    //  业务接口
    // ============================================================

    /**
     * 聚合支付下单（JSAPI / 小程序 / APP）
     *
     * @param array $data 业务参数（req_date / req_seq_id / huifu_id / trade_type / trans_amt / goods_desc / notify_url / wx_data / alipay_data ...）
     * @return array 汇付返回 data（含 hf_seq_id / trans_stat / pay_info / miniapp_data 等）
     * @throws PayException
     */
    public function jspay(array $data): array
    {
        return $this->request(self::PATH_JSPAY, $data);
    }

    /**
     * 交易查询
     * @throws PayException
     */
    public function query(array $data): array
    {
        return $this->request(self::PATH_QUERY, $data);
    }

    /**
     * 关单
     * @throws PayException
     */
    public function close(array $data): array
    {
        return $this->request(self::PATH_CLOSE, $data);
    }

    /**
     * 退款
     * @throws PayException
     */
    public function refund(array $data): array
    {
        return $this->request(self::PATH_REFUND, $data);
    }

    /**
     * 退款查询
     * @throws PayException
     */
    public function refundQuery(array $data): array
    {
        return $this->request(self::PATH_REFUND_QUERY, $data);
    }

    // ============================================================
    //  统一收银台（托管支付）
    //  说明：与聚合支付共用同一套信封与签名规则（request() 内部处理），
    //        差异仅在接口路径与业务字段（如预下单类型、退款金额字段 ord_amt）。
    // ============================================================

    /**
     * 收银台预下单
     *
     * 业务参数：req_date / req_seq_id / huifu_id / pre_order_type / trans_amt /
     *          goods_desc / notify_url / hosting_data 等
     *
     * @throws PayException
     */
    public function hostingPreorder(array $data): array
    {
        return $this->request(self::PATH_HOSTING_PREORDER, $data);
    }

    /**
     * 收银台交易查询（原交易定位：huifu_id + org_req_date + org_req_seq_id，或 party_order_id）
     * @throws PayException
     */
    public function hostingQuery(array $data): array
    {
        return $this->request(self::PATH_HOSTING_QUERY, $data);
    }

    /**
     * 收银台退款（金额字段为 ord_amt；线上退款需 risk_check_data 与 terminal_device_data）
     * @throws PayException
     */
    public function hostingRefund(array $data): array
    {
        return $this->request(self::PATH_HOSTING_REFUND, $data);
    }

    /**
     * 收银台退款查询
     * @throws PayException
     */
    public function hostingRefundQuery(array $data): array
    {
        return $this->request(self::PATH_HOSTING_REFUND_QUERY, $data);
    }

    /**
     * 收银台关单
     * @throws PayException
     */
    public function hostingClose(array $data): array
    {
        return $this->request(self::PATH_HOSTING_CLOSE, $data);
    }

    /**
     * 渠道号与场景类型参数（服务商要求 channel_no 与 pay_scene 配合使用）
     *
     * 依据汇付接口文档：
     * - 交易走自有渠道时需上送 channel_no（联系汇付联调运维获取）；
     * - 指定 channel_no 时必须同时上送 pay_scene（取值见微信业务开通类型说明，示例 02）；
     * - 两者均可在后台按渠道（微信/支付宝）配置，留空则不上送、由汇付取默认配置。
     *
     * @param string $tradeType 交易类型：T_* 取微信配置，A_* 取支付宝配置
     * @return array 需追加到 data 的参数
     */
    public function channelParams(string $tradeType): array
    {
        $prefix = strpos($tradeType, 'A_') === 0 ? 'alipay' : 'wechat';
        $channelNo = trim((string)($this->config[$prefix . 'ChannelNo'] ?? ''));
        $payScene = trim((string)($this->config[$prefix . 'PayScene'] ?? ''));

        if ($channelNo === '') {
            if ($payScene !== '') {
                Log::warning('汇付配置：设置了场景类型(pay_scene)但未设置渠道号(channel_no)，该值不会上送', [
                    'trade_type' => $tradeType,
                    'pay_scene'  => $payScene,
                ]);
            }
            return [];
        }

        $params = ['channel_no' => $channelNo];
        if ($payScene !== '') {
            $params['pay_scene'] = $payScene;
        } else {
            Log::warning('汇付配置：已设置渠道号(channel_no)但未设置场景类型(pay_scene)，可能被汇付按默认配置处理或报参数错误', [
                'trade_type' => $tradeType,
                'channel_no' => $channelNo,
            ]);
        }

        return $params;
    }

    // ============================================================
    //  异步通知
    // ============================================================

    /**
     * 解析异步通知报文
     *
     * 汇付异步通知为 application/x-www-form-urlencoded，信封字段：
     *   resp_code / resp_desc / resp_data(JSON 字符串) / sign
     * 出货类（进件/配置）接口才使用 data 字段，此处同时兼容。
     *
     * @param array $params 回调参数（通常为 request()->post()）
     * @return array{verified:bool,data:array,resp_code:string,resp_desc:string,resp_data:string}
     */
    public function parseNotify(array $params): array
    {
        $respData = $params['resp_data'] ?? ($params['data'] ?? '');
        $sign = (string)($params['sign'] ?? '');

        // resp_data 可能是 JSON 字符串，也可能被上层解析为数组
        if (is_array($respData)) {
            $raw = json_encode($respData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } else {
            $raw = (string)$respData;
        }

        // 兜底：部分通道会做一次 urlencode
        if ($raw !== '' && strpos(ltrim($raw), '{') !== 0) {
            $decoded = urldecode($raw);
            if ($decoded !== $raw && strpos(ltrim($decoded), '{') === 0) {
                $raw = $decoded;
            }
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }

        // 验签原文依次尝试：resp_data 原串（异步通知规范）→ sort_dict 规范化串 → 原始键序串。
        // 任一通过即验签成功，避免因签名原文约定差异导致合法回调被丢弃。
        $verified = $this->verify($raw, $sign)
            || ($data !== [] && (
                $this->verify($this->verifyContent($data), $sign)
                || $this->verify($this->jsonEncode($data), $sign)
            ));

        if (!$verified) {
            Log::error('汇付异步通知验签失败', [
                'resp_code' => $params['resp_code'] ?? '',
                'sign'      => $sign,
            ]);
        }

        return [
            'verified'  => $verified,
            'data'      => $data,
            'resp_code' => (string)($params['resp_code'] ?? ''),
            'resp_desc' => (string)($params['resp_desc'] ?? ''),
            'resp_data' => $raw,
        ];
    }

    /**
     * 异步通知应答（汇付要求返回 200 + RECV_ORD_ID_{请求流水号}）
     */
    public function buildNotifyResponse(string $reqSeqId): string
    {
        return 'RECV_ORD_ID_' . $reqSeqId;
    }

    /**
     * 生成接口请求流水号（查询/关单/退款查询等非原单场景使用）
     */
    public function newRequestId(string $prefix = 'R'): string
    {
        return $prefix . date('YmdHis') . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    // ============================================================
    //  签名 / 验签
    // ============================================================

    /**
     * 生成 data 签名
     * @throws PayException
     */
    public function sign(array $data): string
    {
        $content = $this->signContent($data);
        $signature = '';
        $ok = openssl_sign($content, $signature, $this->privateKey(), OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new PayException('汇付签名失败：请检查商户私钥配置');
        }
        return base64_encode($signature);
    }

    /**
     * 验签（原文 + Base64 签名）
     */
    public function verify(string $raw, string $sign): bool
    {
        if ($raw === '' || $sign === '') {
            return false;
        }
        $signature = base64_decode($sign, true);
        if ($signature === false) {
            return false;
        }
        try {
            return openssl_verify($raw, $signature, $this->publicKey(), OPENSSL_ALGO_SHA256) === 1;
        } catch (\Throwable $e) {
            Log::error('汇付验签异常', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 请求加签原文（严格对齐官方 SDK dg_sdk）
     *
     * 官方构造顺序：pop_empty_value（移除 null / '' / {} / []）
     *   → sort_dict（key ASCII 升序，剔除 null）
     *   → json.dumps(ensure_ascii=False, separators=(',', ':'))
     * 即：空值不参与签名、键升序、紧凑 JSON（不转义斜杠与 Unicode）。
     */
    public function signContent(array $data): string
    {
        // 必须递归：实测（2026-11-05）嵌套字典键序逆序、或嵌套里残留 ''/null 都会 922 验签失败
        $params = $this->sortRecursive($this->filterEmptyParams($data));
        return $this->jsonEncode($params);
    }

    /**
     * 递归按键 ASCII 升序（对应官方 sort_dict 的递归实现）
     *
     * 只对关联数组排序；纯索引数组（列表）保持原序，避免破坏 acct_infos 顺序语义。
     */
    protected function sortRecursive(array $params): array
    {
        if (!array_is_list($params)) {
            ksort($params);
        }
        foreach ($params as $k => $v) {
            if (is_array($v)) {
                $params[$k] = $this->sortRecursive($v);
            }
        }
        return $params;
    }

    /**
     * 响应/通知验签原文（严格对齐官方 SDK verify_sign）
     *
     * 官方验签只做 sort_dict（仅剔除 null，保留空串），不做 pop_empty_value，
     * 与请求加签的原文规则不同，故单独提供，避免混用导致验签失败。
     */
    public function verifyContent(array $data): string
    {
        // 与官方 sort_dict 一致：递归剔除 null（保留空串）+ 递归按键升序
        $params = $this->sortRecursive($this->filterNullRecursive($data));
        return $this->jsonEncode($params);
    }

    /** 递归剔除 null，保留空串（响应/通知验签口径） */
    protected function filterNullRecursive(array $params): array
    {
        $result = [];
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $value = $this->filterNullRecursive($value);
            }
            if ($value === null) {
                continue;
            }
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * 移除空值参数（对应官方 pop_empty_value：null / '' / 空数组；递归）
     *
     * 实测（2026-11-05）：只处理顶层会让嵌套里的 ''/null 残留在报文中，
     * 网关按递归规则重算签名后与本地原文不一致 → HTTP 922 验签失败。
     */
    protected function filterEmptyParams(array $params): array
    {
        $result = [];
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $value = $this->filterEmptyParams($value);
                if ($value === []) {
                    continue;
                }
            }
            if ($value === null || $value === '') {
                continue;
            }
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * 紧凑 JSON（对应 json.dumps(ensure_ascii=False, separators=(',', ':'))）
     */
    protected function jsonEncode(array $params): string
    {
        $json = json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $json === false ? '' : $json;
    }

    // ============================================================
    //  请求发送
    // ============================================================

    /**
     * 组装信封、签名、发送请求、校验响应签名与业务码
     *
     * @param string      $path      接口路径
     * @param array       $data      业务参数
     * @param string|null $productId 产品号（出款/查单各自产品号不同，见方案 §4.2；null 用默认）
     * @return array 响应 data 部分
     * @throws PayException
     */
    protected function request(string $path, array $data, ?string $productId = null, array $extraSuccessCodes = []): array
    {
        $this->assertConfig();

        // 与官方 SDK 一致：空值参数既不参与签名也不上送，避免签名原文与网关侧不一致
        $data = $this->filterEmptyParams($data);

        // 信封字段与顺序对齐官方 SDK：sys_id / product_id / sign / data
        $envelope = [
            'sys_id'     => (string)($this->config['sysId'] ?? ''),
            'product_id' => $productId !== null && $productId !== ''
                ? $productId
                : (string)($this->config['productId'] ?? ''),
            'sign'       => $this->sign($data),
            'data'       => $data,
        ];

        $url = rtrim($this->gateway(), '/') . $path;
        $body = json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            throw new PayException('汇付请求参数编码失败');
        }

        $response = $this->httpPost($url, $body);

        $parsed = json_decode($response, true);
        if (!is_array($parsed)) {
            Log::error('汇付响应解析失败', ['path' => $path, 'response' => $response]);
            // 拿到了响应但无法解析：结果未知，禁止按失败处理（出款必须查单）
            throw new PayoutUncertainException('汇付响应格式异常', PayoutUncertainException::REASON_EMPTY);
        }

        $respData = $parsed['data'] ?? [];
        if (!is_array($respData)) {
            $respData = [];
        }

        // 响应验签（可通过 huifu_checkResponseSign=0 在联调期临时关闭）
        if ($this->checkResponseSign()) {
            $sign = (string)($parsed['sign'] ?? '');
            // 验签原文兼容两种可能：规范化串（sort_dict：仅剔除 null + ksort）与原始键序序列化
            // （json_decode 保留响应键序，重新 encode 可得原串）。任一通过即验签成功，
            // 依然要求有效 RSA 签名，兼顾问安全与跨实现兼容。
            $verified = $sign !== ''
                && ($this->verify($this->verifyContent($respData), $sign)
                    || $this->verify($this->jsonEncode($respData), $sign));
            if (!$verified) {
                Log::error('汇付响应验签失败', [
                    'path'     => $path,
                    'sys_id'   => $this->config['sysId'] ?? '',
                    'response' => $parsed,
                ]);
                // 验签失败无法判断业务是否已受理，归入未知态（出款必须查单）
                throw new PayoutUncertainException('汇付响应验签失败', PayoutUncertainException::REASON_SIGN);
            }
        }

        // 业务码判定：resp_code 可能在 data 内，也可能在信封层
        $code = (string)($respData['resp_code'] ?? ($parsed['resp_code'] ?? ''));
        $allowedCodes = $extraSuccessCodes === []
            ? self::SUCCESS_CODES
            : array_merge(self::SUCCESS_CODES, $extraSuccessCodes);
        if (!in_array($code, $allowedCodes, true)) {
            $desc = (string)($respData['resp_desc'] ?? ($parsed['resp_desc'] ?? '未知错误'));
            $bankMsg = (string)($respData['bank_message'] ?? ($parsed['bank_message'] ?? ''));
            Log::error('汇付接口业务失败', [
                'path'     => $path,
                'resp_code' => $code,
                'resp_desc' => $desc,
                'bank_message' => $bankMsg,
            ]);
            throw new PayException('汇付接口错误(' . $code . ')：' . $desc . ($bankMsg !== '' ? ' / ' . $bankMsg : ''));
        }

        return $respData;
    }

    /**
     * HTTP POST（JSON）
     *
     * 诊断说明：curl_errno=0 但响应体为空，通常是网关/WAF 直接拒绝（如 403/204、
     * 出口 IP 未加白、产品未开通）而非网络不通，因此必须记录 HTTP 状态码、响应头与
     * 请求报文，否则只能看到"响应为空"而无法定位。
     *
     * @throws PayException
     */
    protected function httpPost(string $url, string $body): string
    {
        $responseHeaders = [];
        // 超时可按业务覆盖：出款走 5s/8s，避免阻塞 fast 队列（方案 §4.6.3）
        $timeouts = $this->timeouts();

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body); // Content-Length 由 curl 依报文自动生成
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int)($timeouts['total'] ?? 30));
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int)($timeouts['connect'] ?? 10));
        $requestHeaders = [
            'Content-Type: application/json;charset=utf-8',
            'Accept: application/json',
            // 官方 SDK 通过请求头 signType 声明签名算法（取值 RSA）；缺失会导致网关验签失败（HTTP 922）
            'signType: ' . $this->signType(),
            // 部分支付网关 WAF 会拦截无 User-Agent 的请求并返回空响应，这里显式声明
            'User-Agent: mall-2601-huifu/1.0',
        ];
        curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        // 采集响应头（用于定位无响应体的网关拒绝）
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, $line) use (&$responseHeaders) {
            $trimmed = trim($line);
            if ($trimmed !== '' && count($responseHeaders) < 30) {
                $responseHeaders[] = $trimmed;
            }
            return strlen($line);
        });

        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $info = curl_getinfo($ch);
        curl_close($ch);

        $context = [
            'url'          => $url,
            'http_code'    => (int)($info['http_code'] ?? 0),
            'content_type' => (string)($info['content_type'] ?? ''),
            'primary_ip'   => (string)($info['primary_ip'] ?? ''),
            'total_time'   => round((float)($info['total_time'] ?? 0), 3),
            'connect_time' => round((float)($info['connect_time'] ?? 0), 3),
            'req_headers'  => $requestHeaders,
            'resp_headers' => $responseHeaders,
        ];

        if ($errno) {
            Log::error('汇付请求失败', array_merge($context, ['errno' => $errno, 'error' => $error]));
            // 网络失败/超时：请求可能已被受理，结果未知
            throw new PayoutUncertainException('汇付请求失败：' . $error, PayoutUncertainException::REASON_NETWORK);
        }
        if (!is_string($response) || $response === '') {
            // 空响应体：网关在业务处理前直接拒绝。实测 api.huifu.com 对未授权请求统一返回
            // HTTP 922 空响应（无论表头/签名/sign_type 如何），因此需按状态码给出可操作提示。
            // 报文可能含姓名/身份证/卡号，统一走脱敏钩子（方案 §4.4-3 / §8.3）。
            Log::error('汇付响应为空', $context);
            Log::error('汇付空响应-请求报文', ['payload' => $this->decodeRedacted($body)]);

            $hint = match ($context['http_code']) {
                // 实测 2026-11-05：922 与 IP 白名单无关，绝大多数是「签名原文不一致」
                // （String(json) 字段传成对象 / 嵌套键序未排序 / 空值未剔除），其次是产品未开通
                922     => '网关拒绝（HTTP 922 空响应）：优先查签名原文一致性——String(json) 字段是否传成对象、嵌套键序与空值处理是否正确；其次查系统号/产品号是否开通',
                401,
                403     => '网关鉴权失败：请核对系统号/产品号与出口 IP 白名单',
                204     => '网关无内容返回：请核对产品开通状态',
                default => '请检查出口 IP 白名单与产品开通状态',
            };
            throw new PayoutUncertainException(
                sprintf('汇付响应为空（HTTP %d）：%s', $context['http_code'], $hint),
                PayoutUncertainException::REASON_EMPTY
            );
        }
        // 成功链路只记 debug，且脱敏；生产默认不输出，避免敏感信息成批落盘
        Log::debug('汇付请求报文', ['payload' => $this->decodeRedacted($body)]);
        return $response;
    }

    /**
     * 超时配置（秒）：资金类接口在子类覆盖为更短，避免阻塞队列进程
     *
     * @return array{connect:int,total:int}
     */
    protected function timeouts(): array
    {
        return ['connect' => 10, 'total' => 30];
    }

    /**
     * 报文脱敏钩子：子类按业务覆盖（姓名/身份证/卡号/手机号）。
     * 默认原样返回，保证既有收款链路行为不变。
     */
    protected function redactPayload(array $data): array
    {
        return $data;
    }

    /** 从请求报文中取出 data 层并脱敏（仅用于日志） */
    protected function decodeRedacted(string $body): array
    {
        $parsed = json_decode($body, true);
        if (!is_array($parsed)) {
            return ['_raw' => '[unparsable]'];
        }
        $data = is_array($parsed['data'] ?? null) ? $parsed['data'] : $parsed;
        return $this->redactPayload($data);
    }

    // ============================================================
    //  配置与密钥
    // ============================================================

    protected function gateway(): string
    {
        $gateway = (string)($this->config['gateway'] ?? '');
        if ($gateway === '') {
            $gateway = $this->isTest ? self::GATEWAY_TEST : self::GATEWAY_PROD;
        }
        return $gateway;
    }

    /**
     * 签名类型（官方 SDK 通过请求头 signType 声明）
     *
     * 官方 Java / Python SDK 取值均为 "RSA"，其算法即 SHA256withRSA；
     * 历史配置中的 "RSA2" / "SHA256WITHRSA" 属同一算法的常见别名，统一归一为官方取值。
     */
    protected function signType(): string
    {
        $type = strtoupper(trim((string)($this->config['signType'] ?? '')));
        if ($type === '' || $type === 'RSA2' || $type === 'SHA256WITHRSA') {
            return 'RSA';
        }
        return $type;
    }

    protected function checkResponseSign(): bool
    {
        // 未配置时默认开启验签
        if (!array_key_exists('checkResponseSign', $this->config)) {
            return true;
        }
        return (string)$this->config['checkResponseSign'] !== '0';
    }

    /**
     * 必填配置校验
     * @throws PayException
     */
    protected function assertConfig(): void
    {
        $missing = [];
        foreach (['sysId' => '系统号(sys_id)', 'productId' => '产品号(product_id)'] as $key => $label) {
            if (empty($this->config[$key])) {
                $missing[] = $label;
            }
        }
        if (empty($this->config['merchantPrivateKey'])) {
            $missing[] = '商户私钥';
        }
        // 响应/回调验签依赖汇付公钥：开启验签时必须配置，否则会被误报为"验签失败"
        if ($this->checkResponseSign()
            && empty($this->config['publicKey'])
            && empty($this->config['huifuPublicKey'])) {
            $missing[] = '汇付公钥';
        }
        if (!empty($missing)) {
            throw new PayException('汇付配置不完整，缺少：' . implode('、', $missing));
        }
    }

    /**
     * 解析商户私钥
     *
     * 兼容后台常见填写形态：标准多行 PEM、单行（标记与 Base64 粘连）PEM、
     * 无标记的纯 Base64（PKCS#8 / PKCS#1）、Windows 换行、JSON 转义 \n、UTF-8 BOM。
     *
     * @throws PayException
     */
    protected function privateKey()
    {
        $key = $this->normalizePem((string)($this->config['merchantPrivateKey'] ?? ''));
        if ($key === '') {
            throw new PayException('汇付商户私钥未配置');
        }

        foreach ($this->pemCandidates($key, 'PRIVATE') as $pem) {
            $res = openssl_pkey_get_private($pem);
            if ($res !== false) {
                return $res;
            }
        }
        throw new PayException('汇付商户私钥格式错误，无法解析' . $this->opensslErrorSuffix());
    }

    /**
     * 解析汇付公钥（用于验签）
     * @throws PayException
     */
    protected function publicKey()
    {
        $key = (string)($this->config['publicKey'] ?? ($this->config['huifuPublicKey'] ?? ''));
        $key = $this->normalizePem($key);
        if ($key === '') {
            throw new PayException('汇付公钥未配置');
        }

        foreach ($this->pemCandidates($key, 'PUBLIC') as $pem) {
            $res = openssl_pkey_get_public($pem);
            if ($res !== false) {
                return $res;
            }
        }
        throw new PayException('汇付公钥格式错误，无法解析' . $this->opensslErrorSuffix());
    }

    /**
     * 诊断用：由配置的商户私钥推导出对应公钥
     *
     * 用途：与「汇付控台 → 开发设置 → 密钥管理」登记的商户公钥逐字比对，
     * 判断 922（签名错误）是否由密钥不配对引起。公钥非敏感信息，可安全输出。
     *
     * @return array{pem:string,single:string,bits:int}
     * @throws PayException
     */
    public function merchantPublicKey(): array
    {
        $details = openssl_pkey_get_details($this->privateKey());
        $pem = (string)($details['key'] ?? '');
        return [
            'pem'    => $pem,
            'single' => (string)preg_replace('/-----[^-]+-----|\s+/', '', $pem),
            'bits'   => (int)($details['bits'] ?? 0),
        ];
    }

    /**
     * 诊断用：密钥文本摘要（长度 / 标记类型 / 是否加密），不泄露密钥内容
     *
     * @return array{length:int,marker:string,encrypted:bool,preview:string}
     */
    public function keyDigest(string $keyName = 'merchantPrivateKey'): array
    {
        $raw = (string)($this->config[$keyName] ?? '');
        $raw = $this->normalizePem($raw);
        $marker = '';
        if (preg_match('/-----BEGIN ([^-]+)-----/', $raw, $m)) {
            $marker = trim($m[1]);
        }
        $len = strlen($raw);
        $preview = $len <= 40 ? $raw : substr($raw, 0, 16) . ' ...... ' . substr($raw, -16);
        return [
            'length'    => $len,
            'marker'    => $marker,
            'encrypted' => stripos($raw, 'ENCRYPTED') !== false,
            'preview'   => $preview,
        ];
    }

    /**
     * 生成候选 PEM 列表（逐个尝试，任一可解析即成功）
     *
     * 关键点：不能因为文本里含 "-----BEGIN" 就只试原样——后台粘贴常出现
     * 「标记与 Base64 粘连成一行」导致 OpenSSL 解析失败，需剥离标记后重新按标准 PEM 包裹。
     *
     * @param string $key 归一化后的密钥文本
     * @param string $kind PRIVATE|PUBLIC
     * @return string[]
     */
    protected function pemCandidates(string $key, string $kind): array
    {
        $candidates = [$key];

        // 剥离 BEGIN/END 标记与全部空白，得到纯 Base64 体，再按标准 PEM 重新包裹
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

    /**
     * 取 OpenSSL 最近一次错误信息，便于定位密钥解析失败原因
     */
    protected function opensslErrorSuffix(): string
    {
        $error = '';
        while (($msg = openssl_error_string()) !== false) {
            $error = (string)$msg; // 取最后一条
        }
        return $error === '' ? '' : '：' . $error;
    }

    /**
     * 归一化 PEM 文本
     *
     * 处理三类常见污染：配置中存储的 \n / \r 字面量转义、UTF-8 BOM、首尾空白。
     */
    protected function normalizePem(string $key): string
    {
        // '\n' / '\r' 单引号字面量即反斜杠+n/r，替换为真实换行 / 移除
        $key = str_replace(['\\n', '\\r'], ["\n", ''], $key);
        $key = (string)preg_replace('/^\xEF\xBB\xBF/', '', $key);
        return trim($key);
    }
}
