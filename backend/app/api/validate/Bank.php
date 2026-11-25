<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/11
 * Time: 16:34
 */

namespace app\api\validate;

use app\common\basic\BaseValidate;

class Bank extends BaseValidate
{
    protected $rule = [
        'true_name|收款人姓名' => 'require',
        'pay_bank|银行名称' => 'require',
        'pay_card|银行卡号' => 'require',
        'pay_type|支付方式' => 'require',
        'id|提现id' => 'require',
    ];

    protected $scene = [
        'add' => ['true_name','pay_bank','pay_card','pay_type'],
        'edit' => ['true_name','pay_bank','pay_card','pay_type','id'],
    ];
}