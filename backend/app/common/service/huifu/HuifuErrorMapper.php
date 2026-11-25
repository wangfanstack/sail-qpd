<?php
/**
 * 汇付出款错误分类与文案映射
 *
 * 目标（方案 §7.5）：
 *   1) 把「明确失败」拆成 用户侧不可恢复 / 平台侧可恢复 / 需查单 / 重复交易 / 配置缺陷；
 *   2) 对外只输出中性文案，汇付原始 resp_desc 仅进 huifu_trade_log 与后台；
 *   3) 判断依据集中一处，禁止业务层散落 str_contains 关键词。
 */

namespace app\common\service\huifu;

class HuifuErrorMapper
{
    /** 重复交易（同 req_seq_id 已受理） */
    public const CLASS_DUPLICATE = 'duplicate';
    /** 结果未定，必须查单 */
    public const CLASS_UNCERTAIN = 'uncertain';
    /** 平台侧可恢复（余额不足等）→ 待重发，不退款 */
    public const CLASS_RECOVERABLE = 'recoverable';
    /** 用户侧不可恢复（卡号/户名/证件/冻结/超限）→ 退款 */
    public const CLASS_FATAL = 'fatal';
    /** 参数/配置缺陷（产品号、权限、费率、分账金额）→ 人工修复 */
    public const CLASS_CONFIG = 'config';

    /** 重复交易 */
    private const DUPLICATE_CODES = ['20000000'];

    /** 配置/参数类（需人工修复，重试无意义） */
    private const CONFIG_CODES = [
        '10000000', // 参数校验失败
        '21000000', // 必填二选一缺失 / 钱包类型非法
        '11000000', // 访问限制权限（接口/产品未开通，实测取现接口返回此码）
        '22000004', // 暂未开通权限（实测余额支付返回此码）
        '22000000', // 产品号不存在或状态异常
        '22000002', // 商户信息不存在/状态异常
        '22000003', // 账户信息不存在/状态异常
        '22000004', // 暂未开通权限
        '22000005', // 取现卡序列号信息不存在 / 费率未配置 / 手续费计算错误
        '23000002', // 出款方不从属于交易发起方
        '23000003', // 分账金额总和不等于交易金额 / 金额不足以支付内扣手续费
        '23000004', // 延迟户/充值户不可作为出账方
    ];

    /** 用户侧不可恢复的关键词（命中即退款，不再重试） */
    private const FATAL_KEYWORDS = [
        '卡号', '户名', '姓名', '证件', '冻结', '超限', '黑名单',
        '账户状态异常', '卡状态', '不支持该卡', '四要素',
    ];

    /** 平台侧可恢复的关键词（命中即转「待重发」） */
    private const RECOVERABLE_KEYWORDS = [
        '余额不足', '可用余额', '账户余额不足', '额度不足', '余额不够',
    ];

    /** 结果未定的关键词（必须查单） */
    private const UNCERTAIN_KEYWORDS = [
        '部分成功', '交易中间态', '交易存在风险', '处理中',
    ];

    /**
     * 分类
     *
     * @param string $code resp_code（可能为空：如 HTTP 空响应场景由调用方先判 uncertain）
     * @param string $desc resp_desc / trans_desc / bank_message
     * @param string $biz  pay|cash
     */
    public static function classify(string $code, string $desc = '', string $biz = 'pay'): string
    {
        if (in_array($code, self::DUPLICATE_CODES, true)) {
            return self::CLASS_DUPLICATE;
        }
        foreach (self::UNCERTAIN_KEYWORDS as $kw) {
            if ($desc !== '' && mb_strpos($desc, $kw) !== false) {
                return self::CLASS_UNCERTAIN;
            }
        }
        foreach (self::RECOVERABLE_KEYWORDS as $kw) {
            if ($desc !== '' && mb_strpos($desc, $kw) !== false) {
                return self::CLASS_RECOVERABLE;
            }
        }
        foreach (self::FATAL_KEYWORDS as $kw) {
            if ($desc !== '' && mb_strpos($desc, $kw) !== false) {
                return self::CLASS_FATAL;
            }
        }
        if (in_array($code, self::CONFIG_CODES, true)) {
            // 22000005 有三种语义：卡序列号不存在（用户侧，需重绑）/ 费率未配置 / 手续费计算错误
            if ($biz === 'cash' && $code === '22000005') {
                $isCardIssue = $desc !== ''
                    && (mb_strpos($desc, '卡序列号') !== false || mb_strpos($desc, '卡信息') !== false);
                return $isCardIssue ? self::CLASS_FATAL : self::CLASS_CONFIG;
            }
            // 23000003 两种语义：
            //   pay  → 分账金额总和不等于交易金额（本地组装错、请求被拒、未发生资金变动）→ 退款
            //   cash → 提现金额不足以支付内扣手续费（费率未按 0 配置）→ 配置类，不退款
            if ($biz === 'pay' && $code === '23000003') {
                return self::CLASS_FATAL;
            }
            return self::CLASS_CONFIG;
        }
        // 兜底：不确定「是不是用户的问题」时，选择不退款（待重发/人工），
        // 因为误退款 + 后续重发会造成双付，代价高于多一笔人工处理。
        return self::CLASS_RECOVERABLE;
    }

    /** 展示给用户的中性文案（不含机构名/错误码/内部字段） */
    public static function userMessage(string $class): string
    {
        return match ($class) {
            self::CLASS_FATAL => '提现失败，资金已退回',
            self::CLASS_DUPLICATE => '提现处理中，请稍后查看',
            self::CLASS_CONFIG, self::CLASS_UNCERTAIN, self::CLASS_RECOVERABLE => '提现处理中，请稍后查看',
            default => '提现处理中，请稍后查看',
        };
    }

    /** 后台可见的处置建议（可含内部信息，但不含个人敏感信息） */
    public static function adminHint(string $class, string $code, string $desc): string
    {
        $tail = $code !== '' ? "（resp_code={$code}" . ($desc !== '' ? "，{$desc}" : '') . '）' : '';
        return match ($class) {
            self::CLASS_DUPLICATE => '重复交易：同流水已受理，应立即查单确认结果' . $tail,
            self::CLASS_UNCERTAIN => '结果未定：必须查单，禁止判失败或退款' . $tail,
            self::CLASS_RECOVERABLE => '平台侧可恢复失败：资金补足/问题排除后由后台重发' . $tail,
            self::CLASS_FATAL => '用户侧不可恢复失败：可回冲并退回平台余额' . $tail,
            self::CLASS_CONFIG => '参数/配置缺陷：检查产品号、权限、费率、分账金额，修复后重发' . $tail,
            default => '未知失败' . $tail,
        };
    }
}
