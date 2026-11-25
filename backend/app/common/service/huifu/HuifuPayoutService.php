<?php
/**
 * 汇付出款接口（斗拱 v2）
 *
 * 覆盖三类资金动作 + 两类查单：
 *   acctPay    余额支付（平台户 → 用户户，走 acct_split_bunch 全额分账）
 *   encashment 主动取现（用户户 → 用户银行卡）
 *   refund     回冲（用户户 → 平台户，余额支付反向调用）
 *   queryPay   余额支付查询 /v2/trade/acctpayment/pay/query
 *   queryCash  取现查询 /v2/trade/settlement/query
 *
 * 设计约束（方案 §4.6）：
 *   1) 唯一出口 execute()：统一日志、脱敏、三态，业务层不得直接调 request()；
 *   2) 资金类接口禁止自动重试，未知态一律交给查单（§7.5）；
 *   3) 超时 5s/8s，避免阻塞 fast 队列（与奖金/物流任务共用进程）。
 */

namespace app\common\service\huifu;

use app\common\exceptions\PayException;
use app\common\exceptions\PayoutUncertainException;
use think\facade\Db;
use support\Log;

class HuifuPayoutService extends HuifuService
{
    const PATH_ACCT_PAY       = '/v2/trade/acctpayment/pay';
    const PATH_ACCT_PAY_QUERY = '/v2/trade/acctpayment/pay/query';
    const PATH_ENCASHMENT     = '/v2/trade/settlement/encashment';
    const PATH_CASH_QUERY     = '/v2/trade/settlement/query';

    // ------------------------------------------------------------
    //  产品号（各接口可能不同，留空回退默认 product_id）
    // ------------------------------------------------------------
    protected function payProductId(): string
    {
        return (string)($this->config['payProductId'] ?? '');
    }

    protected function cashProductId(): string
    {
        return (string)($this->config['cashProductId'] ?? '');
    }

    protected function queryProductId(): string
    {
        $q = (string)($this->config['queryProductId'] ?? '');
        return $q;
    }

    /** 资金接口超时收紧（方案 §4.6.3） */
    protected function timeouts(): array
    {
        return ['connect' => 5, 'total' => 8];
    }

    /**
     * 出款报文脱敏（§4.4-3 / §8.3）：禁止姓名、身份证、卡号、手机号明文落日志
     */
    protected function redactPayload(array $data): array
    {
        $rules = [
            'name'      => static fn($v) => mb_substr((string)$v, 0, 1) . '*',
            'cert_no'   => static fn($v) => substr((string)$v, 0, 6) . '********' . substr((string)$v, -4),
            'card_no'   => static fn($v) => '**** **** **** ' . substr((string)$v, -4),
            'mobile_no' => static fn($v) => substr((string)$v, 0, 3) . '****' . substr((string)$v, -4),
        ];
        foreach ($rules as $key => $fn) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $data[$key] = $fn($data[$key]);
            }
        }
        if (isset($data['card_info']) && is_array($data['card_info'])) {
            $data['card_info'] = $this->redactPayload($data['card_info']);
        }
        if (isset($data['risk_check_data']) && is_string($data['risk_check_data'])) {
            $risk = json_decode($data['risk_check_data'], true);
            if (is_array($risk) && isset($risk['ip_addr'])) {
                // IP 保留网段，末位打码
                $risk['ip_addr'] = preg_replace('/\.\d+$/', '.*', (string)$risk['ip_addr']) ?? '*';
                $data['risk_check_data'] = json_encode($risk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        return $data;
    }

    // ============================================================
    //  1. 余额支付：平台 → 用户（单条全额分账）
    // ============================================================
    public function acctPay(PayoutIntent $it, int $gen = 0): HuifuPayoutResult
    {
        $reqSeqId = $this->seq($it->orderSn, 'P', $gen);
        return $this->execute(
            'acct_pay',
            self::PATH_ACCT_PAY,
            $this->mapAcctPayData($it, $reqSeqId),
            $this->payProductId(),
            $it->withdrawId,
            $it->uid
        );
    }

    /**
     * 余额支付字段映射（唯一一处；官方字段名以 #/yuer/api_acctpayzf 为准）
     *
     * 关键点：
     *   - 金额字段是 ord_amt（不是 trans_amt）、描述是 good_desc（不是 goods_desc）
     *   - risk_check_data 必填，且字段名为 snake_case，位置信息三选一（本方案用 ip_addr）
     *   - acct_split_bunch 是 String(json)，不是数组
     *   - fee_type 相关：trans_fee_take_flag=OUT 表示手续费出款方（平台）承担
     */
    protected function mapAcctPayData(PayoutIntent $it, string $reqSeqId): array
    {
        $splitBunch = json_encode([
            'acct_infos' => [
                [
                    'huifu_id' => $it->receiverHuifuId,
                    'div_amt'  => $it->amount,
                ],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $risk = [
            'transfer_type' => (string)($this->config['transferType'] ?? '05'),
            'sub_product'   => '',
            'ip_addr'       => $it->clientIp,
        ];

        return [
            'req_seq_id'           => $reqSeqId,
            'req_date'             => date('Ymd'),
            'out_huifu_id'         => $it->payerHuifuId,
            'ord_amt'              => $it->amount,
            'acct_split_bunch'     => $splitBunch,
            'risk_check_data'      => json_encode($risk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'delay_acct_flag'      => 'N',
            'trans_fee_take_flag'  => 'OUT',
            'good_desc'            => $it->desc,
            'remark'               => $it->desc,
            'notify_url'           => $this->payoutNotifyUrl(),
        ];
    }

    // ============================================================
    //  2. 主动取现：用户 → 银行卡
    // ============================================================
    public function encashment(PayoutIntent $it, int $gen = 0): HuifuPayoutResult
    {
        $reqSeqId = $this->seq($it->orderSn, 'C', $gen);
        return $this->execute(
            'encashment',
            self::PATH_ENCASHMENT,
            $this->mapEncashmentData($it, $reqSeqId),
            $this->cashProductId(),
            $it->withdrawId,
            $it->uid
        );
    }

    /** 取现字段映射（#/jyjs/qx/api_qx）：注意官方字段名 enchashment_channel 拼写 */
    protected function mapEncashmentData(PayoutIntent $it, string $reqSeqId): array
    {
        return [
            'req_seq_id'            => $reqSeqId,
            'req_date'              => date('Ymd'),
            'huifu_id'              => $it->cashHuifuId,   // 取现方 = 用户汇付号
            'cash_amt'              => $it->amount,
            'into_acct_date_type'   => $it->cashType,      // D0/T1/D1/DM
            'token_no'              => $it->tokenNo,       // 快照，非实时读卡
            'fee_type'              => '1',                // 1=总部承担（默认 2=自身承担）
            'remark'                => $it->desc,
            'notify_url'            => $this->payoutNotifyUrl(),
        ];
    }

    // ============================================================
    //  3. 回冲：用户 → 平台（余额支付反向调用）
    // ============================================================
    public function refundBack(PayoutIntent $it, int $gen = 0): HuifuPayoutResult
    {
        $reversed = $it->reversed();
        $reqSeqId = $this->seq($it->orderSn, 'PR', $gen);
        return $this->execute(
            'refund',
            self::PATH_ACCT_PAY,
            $this->mapAcctPayData($reversed, $reqSeqId),
            $this->payProductId(),
            $it->withdrawId,
            $it->uid
        );
    }

    // ============================================================
    //  4. 查单
    // ============================================================
    /**
     * 余额支付查询
     *
     * @param array $q 需含 org_req_date，(org_req_seq_id | org_hf_seq_id)，huifu_id 取平台号
     */
    public function queryPay(array $q): HuifuPayoutResult
    {
        // 两个原交易标识都为空的单还没发起支付，发出去必报 21000000（二选一必填），
        // 属于调用时机错误，不该消耗一次请求与一条失败流水
        if ((string)($q['org_req_seq_id'] ?? '') === '' && (string)($q['org_hf_seq_id'] ?? '') === '') {
            return HuifuPayoutResult::failed('', '该单尚未发起支付，无原交易流水可查');
        }

        return $this->execute(
            'query',
            self::PATH_ACCT_PAY_QUERY,
            $this->mapAcctPayQueryData($q),
            $this->queryProductId(),
            (int)($q['withdraw_id'] ?? 0),
            (int)($q['uid'] ?? 0)
        );
    }

    /** 余额支付查询映射：本接口没有 req_seq_id/req_date（官方示例为准） */
    protected function mapAcctPayQueryData(array $q): array
    {
        $data = [
            'huifu_id'      => (string)($this->config['huifuId'] ?? ''),
            'org_req_date'  => (string)($q['org_req_date'] ?? ''),
        ];
        // 二选一：优先全局流水号（不随代次覆盖）
        if (!empty($q['org_hf_seq_id'])) {
            $data['org_hf_seq_id'] = (string)$q['org_hf_seq_id'];
        } elseif (!empty($q['org_req_seq_id'])) {
            $data['org_req_seq_id'] = (string)$q['org_req_seq_id'];
        }
        return $data;
    }

    /**
     * 取现查询
     *
     * @param array $q 需含 huifu_id（用户号）、org_req_date、(org_req_seq_id | org_hf_seq_id)
     */
    public function queryCash(array $q): HuifuPayoutResult
    {
        // 同上：未发起取现的单没有 cash_req_seq_id / cash_hf_seq_id
        if ((string)($q['org_req_seq_id'] ?? '') === '' && (string)($q['org_hf_seq_id'] ?? '') === '') {
            return HuifuPayoutResult::failed('', '该单尚未发起取现，无原交易流水可查');
        }

        return $this->execute(
            'query',
            self::PATH_CASH_QUERY,
            $this->mapCashQueryData($q),
            $this->queryProductId(),
            (int)($q['withdraw_id'] ?? 0),
            (int)($q['uid'] ?? 0)
        );
    }

    /** 取现查询映射：huifu_id 填取现方（用户号），填平台号会返回"交易不存在" */
    protected function mapCashQueryData(array $q): array
    {
        $data = [
            // 本次查单自身流水（与 org_req_seq_id 语义不同，不可混用）
            'req_seq_id'   => $this->newRequestId('Q'),
            'req_date'     => date('Ymd'),
            'huifu_id'     => (string)($q['huifu_id'] ?? ''),
            'org_req_date' => (string)($q['org_req_date'] ?? ''),
        ];
        if (!empty($q['org_hf_seq_id'])) {
            $data['org_hf_seq_id'] = (string)$q['org_hf_seq_id'];
        } elseif (!empty($q['org_req_seq_id'])) {
            $data['org_req_seq_id'] = (string)$q['org_req_seq_id'];
        }
        return $data;
    }

    // ============================================================
    //  5. 统一执行器
    // ============================================================
    /**
     * @param string $bizType acct_pay|encashment|refund|query
     */
    protected function execute(
        string $bizType,
        string $path,
        array $data,
        ?string $productId,
        int $relId,
        int $uid
    ): HuifuPayoutResult {
        $t0 = microtime(true);
        $httpCode = 0;
        try {
            $resp = $this->request($path, $data, ($productId !== null && $productId !== '') ? $productId : null);
            $result = HuifuPayoutResult::ok($resp);
        } catch (PayoutUncertainException $e) {
            $result = HuifuPayoutResult::uncertain($e->getMessage());
            // 922 只代表「网关空响应」（IP 白名单/产品未开通）；超时、验签失败记为 0（未知），
            // 避免排障时把网络问题误判为白名单问题（方案 §4.4）
            $httpCode = $e->getReason() === PayoutUncertainException::REASON_EMPTY ? 922 : 0;
        } catch (PayException $e) {
            [$code, $desc] = $this->parseBusinessError($e->getMessage());
            $result = HuifuPayoutResult::failed($code, $desc !== '' ? $desc : $e->getMessage());
            $httpCode = 200;
        } catch (\Throwable $e) {
            // 未预期异常同样不能判失败（可能已受理）
            Log::error('汇付出款异常', ['biz' => $bizType, 'rel_id' => $relId, 'error' => $e->getMessage()]);
            $result = HuifuPayoutResult::uncertain($e->getMessage());
        }

        $this->logTrade($bizType, $relId, $uid, $path, $data, $result,
            (int)round((microtime(true) - $t0) * 1000), $httpCode);

        return $result;
    }

    /** 从 "汇付接口错误(CODE)：DESC" 中解析业务码与描述 */
    protected function parseBusinessError(string $message): array
    {
        if (preg_match('/汇付接口错误\(([^)]+)\)：(.*)/u', $message, $m)) {
            return [$m[1], $m[2]];
        }
        return ['', $message];
    }

    /** 写报文流水（脱敏；唯一键冲突只记日志，不影响资金流程） */
    protected function logTrade(
        string $bizType,
        int $relId,
        int $uid,
        string $path,
        array $req,
        HuifuPayoutResult $result,
        int $costMs,
        int $httpCode = 0
    ): void {
        try {
            $status = $result->isOk() ? 1 : ($result->isFailed() ? 0 : 2);
            // 查单没有自身业务流水且会被反复调用：用「原流水前缀+时间+随机」生成唯一日志号，
            // 避免都被归到同一个 req_seq_id 下
            $logSeq = (string)($req['req_seq_id'] ?? '');
            if ($logSeq === '') {
                // 查单会被反复调用：用「原流水前缀 + 时分秒 + 随机」生成 ≤64 字节的唯一日志号
                // （原流水最长 64，直接拼接会超出 huifu_trade_log.req_seq_id 长度而写库失败）
                $origin = (string)($req['org_req_seq_id'] ?? $req['org_hf_seq_id'] ?? '');
                $logSeq = 'Q' . substr($origin, 0, 32) . date('His') . mt_rand(100, 999);
            }
            Db::table('huifu_trade_log')->insert([
                'biz_type'   => $bizType,
                'uid'        => $uid,
                'rel_id'     => $relId,
                'req_seq_id' => $logSeq,
                // 唯一键是 (req_seq_id, attempt_no)：同一流水重复请求时递增，
                // 固定写 1 会让第二次起全部撞键失败，只留第一条
                'attempt_no' => (int)Db::table('huifu_trade_log')->where('req_seq_id', $logSeq)->max('attempt_no') + 1,
                'hf_seq_id'  => $result->hfSeqId(),
                'url'        => $path,
                'req_body'   => json_encode($this->redactPayload($req), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'resp_body'  => json_encode($this->redactPayload($result->data()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'http_code'  => $httpCode,
                'resp_code'  => $result->isOk() ? (string)($result->data()['resp_code'] ?? '00000000') : $result->code(),
                'resp_desc'  => mb_substr($result->msg(), 0, 250),
                'cost_ms'    => $costMs,
                'status'     => $status,
                'create_time' => msectime(),
            ]);
        } catch (\Throwable $e) {
            // 唯一键冲突（同流水重复请求）或表缺失：只告警，不阻断资金流程
            Log::error('汇付报文流水写入失败', [
                'biz'      => $bizType,
                'rel_id'   => $relId,
                'req_seq'  => (string)($req['req_seq_id'] ?? ''),
                'error'    => $e->getMessage(),
            ]);
        }
    }

    /** 出款通知地址（留空按站点域名拼装） */
    protected function payoutNotifyUrl(): string
    {
        $url = (string)($this->config['payoutNotifyUrl'] ?? '');
        if ($url !== '') {
            return $url;
        }
        $domain = rtrim((string)sysConfig('basics', 'domain'), '/');
        return $domain . '/api/pay/notify/huifu-payout';
    }

    /** 流水号派生：WD{order_sn}{suffix}{gen}，gen=0 省略 */
    protected function seq(string $orderSn, string $suffix, int $gen = 0): string
    {
        return 'WD' . $orderSn . $suffix . ($gen > 0 ? (string)$gen : '');
    }
}
