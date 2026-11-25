<?php
/**
 * 汇付出款调用结果（不可变值对象）
 *
 * 三态语义（方案 §4.4 / §7.5）：
 *   OK        接口返回成功码且业务状态明确成功（trans_stat=S）
 *   FAILED    明确失败（resp_code 非成功码 / trans_stat=F），可按失败矩阵处置
 *   UNCERTAIN 结果未知（超时/空响应/验签失败/交易处理中），**只能查单，不可判失败**
 *
 * 注意：OK 仅代表「本次调用成功」，业务是否真正成功须结合 transStat() 判断——
 * 余额支付 `00000100`（交易处理未完成）会被父类 SUCCESS_CODES 放行。
 */

namespace app\common\service\huifu;

final class HuifuPayoutResult
{
    public const OK = 'ok';
    public const FAILED = 'failed';
    public const UNCERTAIN = 'uncertain';

    private function __construct(
        private readonly string $state,
        private readonly array $data = [],
        private readonly string $code = '',
        private readonly string $msg = '',
    ) {
    }

    public static function ok(array $data): self
    {
        return new self(self::OK, $data);
    }

    public static function failed(string $code, string $desc): self
    {
        return new self(self::FAILED, [], $code, $desc);
    }

    public static function uncertain(string $reason): self
    {
        return new self(self::UNCERTAIN, [], '', $reason);
    }

    public function state(): string
    {
        return $this->state;
    }

    public function isOk(): bool
    {
        return $this->state === self::OK;
    }

    public function isFailed(): bool
    {
        return $this->state === self::FAILED;
    }

    public function isUncertain(): bool
    {
        return $this->state === self::UNCERTAIN;
    }

    public function data(): array
    {
        return $this->data;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function msg(): string
    {
        return $this->msg;
    }

    /** 汇付全局流水号 */
    public function hfSeqId(): string
    {
        return (string)($this->data['hf_seq_id'] ?? '');
    }

    /** 余额支付查询为 trans_stat，取现查询为 trans_status，这里统一读取 */
    public function transStat(): string
    {
        return strtoupper((string)($this->data['trans_stat'] ?? $this->data['trans_status'] ?? ''));
    }

    /** 明确成功：只有 trans_stat/trans_status 为 S 才算成功（方案 §7.3：空值=未决） */
    public function isBusinessSuccess(): bool
    {
        if (!$this->isOk()) {
            return false;
        }
        // 空值不视为成功：未知态必须交给查单收敛，否则会把「处理中」当作「已转账」
        return $this->transStat() === 'S';
    }
}
