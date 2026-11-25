<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\pay;

use app\common\basic\BaseValidate;

class OfflineRecord extends BaseValidate
{
    protected $rule = [
        'uid_phone|UID或手机号' => 'require',
        'pv|pv值' => 'integer',
        'amount|收款金额' => 'float',
    ];

    protected $scene = [
        'add' => ['uid_phone', 'pv', 'amount'],
    ];
}