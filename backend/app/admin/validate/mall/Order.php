<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:58
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class Order extends BaseValidate
{
    protected $rule = [
        'order_id|无效订单id' => 'require',
        'goods_ids|请选择要发货的商品' => 'require',
        'goods_ship|请填写要发货的数量' => 'require',
        'express_code|请选择快递物流公司' => 'require',
        'express_number|请填写快递单号' => 'require',
    ];

    protected $scene = [
        'ship_goods' => ['order_id', 'goods_ids','goods_ship','express_code','express_number'],
    ];
}