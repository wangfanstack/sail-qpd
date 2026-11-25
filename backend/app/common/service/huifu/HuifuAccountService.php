<?php
/**
 * 汇付用户进件接口（开户 / 入驻 / 入驻修改 / 申请单查询）
 *
 * 文档映射见方案 §6.3：
 *   POST /v2/user/basicdata/indv   个人开户
 *   POST /v2/user/busi/open        业务入驻
 *   POST /v2/user/busi/modify      入驻修改（换卡）
 *   POST /v2/user/apply/query      申请单状态查询
 *
 * 约定：
 *   - 结果统一用 HuifuPayoutResult 三态返回，调用方不解析原始报文；
 *   - 入驻 `90000000` 表示「受理成功（审核中）」，不是通过（额外成功码放行）；
 *   - 报文含姓名/身份证/卡号，必须脱敏落日志（覆盖 redactPayload）。
 */

namespace app\common\service\huifu;

use app\common\exceptions\PayException;
use app\common\exceptions\PayoutUncertainException;
use support\Log;
use think\facade\Db;

class HuifuAccountService extends HuifuService
{
    const PATH_INDV        = '/v2/user/basicdata/indv';
    const PATH_BUSI_OPEN   = '/v2/user/busi/open';
    const PATH_BUSI_MODIFY = '/v2/user/busi/modify';
    const PATH_APPLY_QUERY = '/v2/user/apply/query';

    /** 入驻受理成功码（审核中，不是通过） */
    const ACCEPTED_CODE = '90000000';

    protected function timeouts(): array
    {
        return ['connect' => 5, 'total' => 15];
    }

    protected function openProductId(): string
    {
        return (string)($this->config['openProductId'] ?? '');
    }

    /** 进件报文脱敏：姓名/身份证/手机号/卡号 */
    /**
     * 数组 → 紧凑 JSON 字符串
     *
     * 官方参数表中 card_info / cash_config / settle_config_list / file_list 等
     * 类型均为 String（jsonObject / jsonArray）。传 PHP 数组会被编码成嵌套对象，
     * 网关按字符串解析后再验签，原文不一致 → HTTP 922（实测 2026-11-05）。
     *
     * @param array|string $value 数组则序列化；已是字符串原样返回
     */
    protected function jsonString($value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (!is_array($value) || $value === []) {
            return '';
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '' : $json;
    }

    protected function redactPayload(array $data): array
    {
        if (isset($data['name']) && $data['name'] !== '') {
            $data['name'] = mb_substr((string)$data['name'], 0, 1) . '*';
        }
        if (isset($data['cert_no']) && $data['cert_no'] !== '') {
            $v = (string)$data['cert_no'];
            $data['cert_no'] = substr($v, 0, 6) . '********' . substr($v, -4);
        }
        if (isset($data['mobile_no']) && $data['mobile_no'] !== '') {
            $v = (string)$data['mobile_no'];
            $data['mobile_no'] = substr($v, 0, 3) . '****' . substr($v, -4);
        }
        if (isset($data['card_info']) && is_array($data['card_info'])) {
            $data['card_info'] = $this->redactPayload($data['card_info']);
        }
        if (isset($data['card_no']) && $data['card_no'] !== '') {
            $data['card_no'] = '**** **** **** ' . substr((string)$data['card_no'], -4);
        }
        return $data;
    }

    // ============================================================
    //  1. 个人开户
    // ============================================================
    /**
     * @param array $indv 见方案 §6.3.1（name/cert_no/cert_validity_type/cert_begin_date/cert_end_date/mobile_no）
     */
    public function indv(array $indv): HuifuPayoutResult
    {
        $data = [
            'req_seq_id'          => $this->newRequestId('I'),
            'req_date'            => date('Ymd'),
            'name'                => (string)($indv['name'] ?? ''),
            'cert_type'           => '00',
            'cert_no'             => (string)($indv['cert_no'] ?? ''),
            'cert_validity_type'  => (int)($indv['cert_validity_type'] ?? 1),
            'cert_begin_date'     => (string)($indv['cert_begin_date'] ?? ''),
            'mobile_no'           => (string)($indv['mobile_no'] ?? ''),
        ];
        // 长期有效不传截止日（传了也忽略）
        if ((int)$data['cert_validity_type'] === 0 && !empty($indv['cert_end_date'])) {
            $data['cert_end_date'] = (string)$indv['cert_end_date'];
        }

        return $this->run('open', self::PATH_INDV, $data, $this->openProductId(), [], (int)($indv['uid'] ?? 0));
    }

    // ============================================================
    //  2. 业务入驻
    // ============================================================
    /**
     * @param array $args huifu_id / upper_huifu_id / card_info / cash_config
     */
    public function busiOpen(array $args): HuifuPayoutResult
    {
        $data = [
            'req_seq_id'       => $this->newRequestId('B'),
            'req_date'         => date('Ymd'),
            'huifu_id'         => (string)($args['huifu_id'] ?? ''),
            'upper_huifu_id'   => (string)($args['upper_huifu_id'] ?? ''),
            // 官方参数表：card_info / cash_config 类型均为 String（jsonObject / jsonArray），
            // 传数组会被当成嵌套对象，网关验签原文不一致 → HTTP 922
            'card_info'        => $this->jsonString($args['card_info'] ?? []),
            // cash_config 为空串时会被 filterEmptyParams 剔除（=不传）；历史上做过「上送失败自动降级」
            // 的重试，现已收敛为纯开关模式（huifu_cashConfigEnable），不再重试，勿再引入隐式降级
            'cash_config'      => $this->jsonString($args['cash_config'] ?? []),
        ];
        if (!empty($args['async_return_url'])) {
            $data['async_return_url'] = (string)$args['async_return_url'];
        }
        // 90000000 = 受理成功（审核中），不是通过
        return $this->run('busi', self::PATH_BUSI_OPEN, $data, $this->openProductId(), [self::ACCEPTED_CODE], (int)($args['uid'] ?? 0));
    }

    // ============================================================
    //  3. 入驻修改（换卡）
    // ============================================================
    public function busiModify(string $huifuId, array $cardInfo, array $cashConfig = [], int $uid = 0): HuifuPayoutResult
    {
        $data = [
            'req_seq_id' => $this->newRequestId('M'),
            'req_date'   => date('Ymd'),
            'huifu_id'   => $huifuId,
            // 同 busi/open：String(json)，不能传数组
            'card_info'  => $this->jsonString($cardInfo),
        ];
        if (!empty($cashConfig)) {
            $data['cash_config'] = $this->jsonString($cashConfig);
        }

        return $this->run('busi_modify', self::PATH_BUSI_MODIFY, $data, $this->openProductId(), [self::ACCEPTED_CODE], $uid);
    }

    // ============================================================
    //  4. 申请单状态查询
    // ============================================================
    public function applyQuery(string $huifuId, string $applyNo, int $uid = 0): HuifuPayoutResult
    {
        $data = [
            'req_seq_id' => $this->newRequestId('A'),
            'req_date'   => date('Ymd'),
            'huifu_id'   => $huifuId,
            'apply_no'   => $applyNo,
        ];

        return $this->run('apply_query', self::PATH_APPLY_QUERY, $data, $this->openProductId(), [], $uid);
    }

    // ============================================================
    //  统一执行
    // ============================================================
    protected function run(string $bizType, string $path, array $data, string $productId = '', array $extraCodes = [], int $uid = 0): HuifuPayoutResult
    {
        $t0 = microtime(true);
        try {
            $resp = $this->request($path, $data, $productId !== '' ? $productId : null, $extraCodes);
            $result = HuifuPayoutResult::ok($resp);
        } catch (PayoutUncertainException $e) {
            $result = HuifuPayoutResult::uncertain($e->getMessage());
        } catch (PayException $e) {
            $code = '';
            $desc = $e->getMessage();
            if (preg_match('/汇付接口错误\(([^)]+)\)：(.*)/u', $desc, $m)) {
                $code = $m[1];
                $desc = $m[2];
            }
            Log::warning('汇付进件接口失败', ['biz' => $bizType, 'code' => $code, 'desc' => $desc]);
            $result = HuifuPayoutResult::failed($code, $desc);
        } catch (\Throwable $e) {
            $result = HuifuPayoutResult::uncertain($e->getMessage());
        }

        // 进件报文同样落流水：出问题时能按 uid / 流水号回溯每一步结果
        $this->logTrade($bizType, $path, $data, $result, (int)round((microtime(true) - $t0) * 1000), $uid);

        return $result;
    }

    /**
     * 写报文流水（脱敏；失败只记日志，不影响业务）
     *
     * 与出款共用 huifu_trade_log：biz_type 区分 open/busi/busi_modify/apply_query。
     */
    protected function logTrade(string $bizType, string $path, array $req, HuifuPayoutResult $result, int $costMs, int $uid = 0): void
    {
        try {
            $seq = (string)($req['req_seq_id'] ?? '');
            if ($seq === '') {
                $seq = $bizType . date('YmdHis') . mt_rand(100, 999);
            }
            $seq = mb_substr($seq, 0, 64);
            $attempt = (int)Db::table('huifu_trade_log')->where('req_seq_id', $seq)->max('attempt_no') + 1;

            Db::table('huifu_trade_log')->insert([
                'biz_type'    => $bizType,
                'uid'         => $uid,
                'rel_id'      => 0,
                'req_seq_id'  => $seq,
                'attempt_no'  => $attempt,
                'hf_seq_id'   => (string)$result->hfSeqId(),
                'url'         => $path,
                'req_body'    => json_encode($this->redactPayload($req), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'resp_body'   => json_encode($this->redactPayload($result->data()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'http_code'   => $this->inferHttpCode($result),
                'resp_code'   => (string)$result->code(),
                'resp_desc'   => mb_substr($result->msg(), 0, 250),
                'cost_ms'     => $costMs,
                'status'      => $result->isOk() ? 1 : ($result->isFailed() ? 0 : 2),
                'create_time' => msectime(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('汇付进件报文流水写入失败', ['biz' => $bizType, 'error' => $e->getMessage()]);
        }
    }

    /** 推断 HTTP 状态码（仅用于排障展示） */
    protected function inferHttpCode(HuifuPayoutResult $result): int
    {
        if ($result->isOk()) {
            return 200;
        }
        if ($result->isUncertain()) {
            return str_contains($result->msg(), 'HTTP 922') ? 922 : 0;
        }
        return 200;
    }
}
