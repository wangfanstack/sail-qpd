<?php

namespace app\common\model\pay;

use app\common\model\BaseModel;

/**
 * payment_type 支付方式表
 * @property integer $id (主键)
 * @property string $area_code 专区类型【shop=商城、recharge=充值】【配置pay_type_model】
 * @property string $title 标题
 * @property string $logo 图片
 * @property string $qrcode 收款码图片
 * @property integer $coin_id 币种id【外部币种对应outside_coin配置，其它为平台币种ID】
 * @property mixed $t_coin_id 组合支付币种【多数组，预留功能】【外部币种对应outside_coin配置，其它为平台币种ID】
 * @property string $ratio 主支付币种比例（组合支付）
 * @property integer $sort 排序
 * @property mixed $app 显示端【多数组，配置：show_app】
 * @property integer $status 开关(0关 1开)
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class PayPayment extends BaseModel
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
    protected $table = 'pay_payment';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * 字段类型声明。
     * 注意：pay_payment 表中 t_coin_id / app 为 MySQL JSON 列。
     * think-orm v4 会自动识别 JSON 列并在 readTransform 时将其 json_decode 为数组，
     * 导致旧代码中 json_decode($item['t_coin_id']) 传入数组而 TypeError。
     * 这里显式声明为 string，关闭 v4 的自动解码，保持返回原始 JSON 字符串，
     * 兼容既有 json_decode / json_encode 业务逻辑。
     */
    protected $type = [
        't_coin_id' => 'string',
        'app'       => 'string',
    ];

}
