<?php
/**
 * 汇付出款异步通知处理
 *
 * 处理顺序（方案 §7.10，不可调换）：
 *   ① 验签 → 失败返回 FAIL（HTTP 500，触发重试 + 人工介入）
 *   ② 反查本地单（pay_req_seq_id / cash_req_seq_id）→ 查不到：ACK 但告警（避免无限重试）
 *   ③ 商户号归属校验（通知 huifu_id ∈ {平台号, 本地用户号}）
 *   ④ 金额校验（ord_amt / cash_amt == finish）
 *   ⑤ 状态迁移（只走 HuifuWithdrawService::applyXxxResult，内部 transit CAS）
 *
 * 注意：
 *   - 余额支付同步成功码是 00000000、异步通知码可能是 10000，取现通知 resp_code 固定 10000；
 *     因此这里**不按 resp_code 判业务成败**，一律看 data 内的 trans_stat / trans_status。
 *   - resp_data 是 JSON 字符串，parseNotify 已解码。
 */

namespace app\common\service\finance;

use app\common\service\huifu\HuifuService;
use support\Log;
use think\facade\Db;

class HuifuPayoutNotifyService
{
    public function handle(array $params): string
    {
        try {
            $huifu = new HuifuService();
            $parsed = $huifu->parseNotify($params);

            if (empty($parsed['verified'])) {
                Log::error('汇付出款通知验签失败', ['resp_code' => $parsed['resp_code'] ?? '']);
                return 'FAIL';
            }

            $data = is_array($parsed['data']) ? $parsed['data'] : [];
            if ($data === []) {
                return 'FAIL';
            }

            $reqSeq = (string)($data['req_seq_id'] ?? '');
            $orgSeq = (string)($data['org_req_seq_id'] ?? '');
            $seq = $reqSeq !== '' ? $reqSeq : $orgSeq;
            if ($seq === '') {
                Log::error('汇付出款通知缺少流水号', ['data' => $data]);
                return 'FAIL';
            }
            $ack = 'RECV_ORD_ID_' . $seq;

            $row = Db::table('finance_withdraw')
                ->where(function ($q) use ($seq) {
                    $q->where('pay_req_seq_id', $seq)->whereOr('cash_req_seq_id', $seq);
                })
                ->whereNull('del_time')
                ->find();
            if (!$row) {
                // 本地无此单：可能是其他系统/测试流量，ACK 防无限重试，但必须告警
                Log::error('汇付出款通知查无单据', ['seq' => $seq]);
                return $ack;
            }
            $row = (array)$row;
            if ((string)$row['channel'] !== 'huifu') {
                return $ack;
            }

            // 商户号归属：通知里的 huifu_id 必须是平台号（付款方）或本地用户号
            $notifyHf = (string)($data['huifu_id'] ?? '');
            if ($notifyHf !== '') {
                $platform = (string)($this->hfConfig()['huifuId'] ?? '');
                $userHf = (string)(Db::table('user_huifu')->where('uid', (int)$row['uid'])->value('huifu_id') ?? '');
                if ($notifyHf !== $platform && $notifyHf !== $userHf) {
                    Log::error('汇付出款通知商户号不属于本平台', ['seq' => $seq, 'huifu_id' => $notifyHf]);
                    return $ack;
                }
            }

            // 金额校验：不一致不改状态，转人工（重试也不会改变结果）
            $amt = (string)($data['ord_amt'] ?? $data['cash_amt'] ?? '');
            if ($amt !== '' && comp($amt, (string)$row['finish'], 2) !== 0) {
                (new HuifuWithdrawService())->transit((int)$row['id'], HuifuWithdrawService::ST_MANUAL, [
                    'remit_msg' => '通知金额与本地不一致',
                ]);
                Log::error('汇付出款通知金额不一致', [
                    'seq' => $seq, 'notify' => $amt, 'local' => (string)$row['finish'],
                ]);
                return $ack;
            }

            $svc = new HuifuWithdrawService();
            $isCash = (string)($row['cash_req_seq_id'] ?? '') === $seq
                || array_key_exists('re_exchange', $data)
                || isset($data['cash_amt']);

            if ($isCash) {
                $svc->applyCashResult($row, $data);
            } else {
                $svc->applyPayResult($row, $data);
            }

            return $ack;
        } catch (\Throwable $e) {
            // 处理异常：返回 FAIL 触发重试，避免漏单（幂等由 transit CAS 保证）
            Log::error('汇付出款通知处理异常', ['error' => $e->getMessage()]);
            return 'FAIL';
        }
    }

    private function hfConfig(): array
    {
        $raw = sysConfig('huifu') ?: [];
        $out = [];
        foreach ($raw as $k => $v) {
            $out[str_replace('huifu_', '', (string)$k)] = $v;
        }
        return $out;
    }
}
