<?php
/**
 * 出款「结果未知」异常
 *
 * 语义：请求可能已到达汇付并被受理，但我方未拿到可信结果
 * （网络超时、HTTP 空响应、验签失败等），**绝不能**按失败处理，
 * 必须走查单收敛（见 docs/汇付提现接入方案-开户代付与取现.md §4.4）。
 *
 * 继承 PayException 以保持既有捕获链路兼容（收款侧 catch 不受影响）。
 */

namespace app\common\exceptions;

class PayoutUncertainException extends PayException
{
    /** 网络层错误（curl errno / 超时） */
    public const REASON_NETWORK = 'network';
    /** HTTP 响应体为空（网关拒绝，常见 922） */
    public const REASON_EMPTY = 'empty';
    /** 响应验签失败 */
    public const REASON_SIGN = 'sign';

    protected string $reason;

    public function __construct(string $message = '', string $reason = self::REASON_NETWORK, \Throwable $previous = null)
    {
        parent::__construct($message, -1, $previous);
        $this->reason = $reason;
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
