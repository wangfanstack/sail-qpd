<?php
/**
 * 提现记录后台校验器
 * save 场景用于审核操作：审核结果 active 必填且只能是 1（通过）/2（失败）
 */

namespace app\admin\validate\finance;

use app\common\basic\BaseValidate;

class Withdraw extends BaseValidate
{
    protected $rule = [
        'id|提现记录'     => 'require',
        'active|审核结果' => 'require|in:1,2',
    ];

    protected $scene = [
        'save' => ['id', 'active'],
    ];
}
