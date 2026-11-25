<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/1
 * Time: 16:25
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Pay extends BaseValidate
{
    protected $rule = [
        'payment_type|支付模块' => 'require',
        'order_sn|订单号' => 'require',
        'payment|支付方式 ' => 'require|array',
        'safe_pwd|交易密码 ' => 'checkSafePwd',
        'channel|支付通道 ' => '',
        'identifier|汇款识别码 ' => 'require',
        'voucher|打款凭据 ' => 'require',
    ];

    protected $scene = [
        'payment' => ['payment_type'],
        'submit' => ['payment_type', 'order_sn', 'payment', 'safe_pwd'],
        'voucher' => ['payment_type', 'order_sn', 'identifier', 'voucher'],
        'status' => ['order_sn'],
    ];

    /**
     * 框架层校验（纵深防御）：
     * 仅做"账户类支付需要且安全密码非空"的前置校验，
     * 真正的哈希比对统一留在 PayService::verifySafePassword（单一可信源），避免双处逻辑不一致。
     */
    protected function checkSafePwd($value, $rule, $data)
    {
        $payment = $data['payment'] ?? [];
        if (!is_array($payment)) {
            return true;
        }
        $outCoins = arrConfig()->getParam('outside_coin') ?? [];
        $outCoinsIds = array_keys((array)$outCoins);
        foreach ($payment as $item) {
            if (is_object($item)) {
                $item = (array)$item;
            }
            if (!is_array($item) || !isset($item[0])) {
                continue;
            }
            // 非外部支付币种（平台账户/余额）即要求提供交易密码；
            // 不依赖金额是否>0，因为金额可能为空/null（服务端自动计算扣减），
            // 真正的哈希比对统一由 PayService::verifySafePassword 负责。
            if (!in_array($item[0], $outCoinsIds)) {
                if (empty($value)) {
                    return '交易密码不能为空';
                }
                break;
            }
        }
        return true;
    }
}