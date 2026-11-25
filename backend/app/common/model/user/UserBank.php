<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_bank 用户银行卡表
 * @property integer $id (主键)
 * @property integer $uid 用户id
 * @property string $username 用户编号
 * @property string $mobile 手机号
 * @property integer $pay_type 支付方式【配置withdraw_to_type】
 * @property string $true_name 收款人姓名
 * @property string $pay_bank 银行名称/微信或其它方式
 * @property string $pay_card 银行账号/微信或其它账号
 * @property string $pay_img 支付二维码图片
 * @property integer $is_default 是否默认(0否 1是)【每个用户只有一个默认支付方式】
 * @property integer $create_time 提交时间
 * @property integer $update_time 最后更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class UserBank extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';
    
    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'user_bank';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
