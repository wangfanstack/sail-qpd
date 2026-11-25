<?php
/**
 * 出款业务意图（语义参数）
 *
 * 目的：把「谁是付款方」「按哪张卡取现」等易错语义固化成对象，
 * 禁止业务层直接拼物理字段（物理映射集中在 HuifuPayoutService::map*Data()）。
 */

namespace app\common\service\huifu;

class PayoutIntent
{
    /** 提现单 ID */
    public int $withdrawId = 0;
    /** 平台用户 ID */
    public int $uid = 0;
    /** 提现单号（用于派生 req_seq_id） */
    public string $orderSn = '';

    /** 付款方汇付号 → out_huifu_id（平台户；回冲时为用户户） */
    public string $payerHuifuId = '';
    /** 分账接收方汇付号 → acct_split_bunch.acct_infos[].huifu_id（用户户；回冲时为平台户） */
    public string $receiverHuifuId = '';
    /** 取现方汇付号 → huifu_id（取现接口里的"取现方"，恒为用户户） */
    public string $cashHuifuId = '';

    /** 金额（元，2 位） */
    public string $amount = '0.00';
    /** 取现卡序列号快照 */
    public string $tokenNo = '';
    /** 到账日期类型 D0/T1/D1/DM */
    public string $cashType = 'T1';
    /** 用途描述（禁止含姓名/卡号） */
    public string $desc = '';
    /** 受理时用户 IP（risk_check_data.ip_addr） */
    public string $clientIp = '';

    public static function fromRow(array $row, array $huifu, array $config = []): self
    {
        $it = new self();
        $it->withdrawId     = (int)($row['id'] ?? 0);
        $it->uid            = (int)($row['uid'] ?? 0);
        $it->orderSn        = (string)($row['order_sn'] ?? '');
        $it->payerHuifuId   = (string)($config['huifuId'] ?? '');
        $it->receiverHuifuId = (string)($huifu['huifu_id'] ?? '');
        $it->cashHuifuId    = (string)($huifu['huifu_id'] ?? '');
        $it->amount         = (string)($row['finish'] ?? '0.00');
        $it->tokenNo        = (string)($row['card_token_no'] ?? '');
        $it->cashType       = (string)($config['cashType'] ?? 'T1');
        $it->desc           = '提现-' . $it->orderSn;
        $it->clientIp       = (string)($row['client_ip'] ?? '');
        return $it;
    }

    /** 回冲意图：用户户 → 平台户 */
    public function reversed(): self
    {
        $it = clone $this;
        $tmp = $it->payerHuifuId;
        $it->payerHuifuId = $it->receiverHuifuId;
        $it->receiverHuifuId = $tmp;
        $it->desc = '回冲-' . $it->orderSn;
        return $it;
    }
}
