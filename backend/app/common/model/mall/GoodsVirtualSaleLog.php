<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * goods_virtual_sale_log 商品虚拟销量流水表
 * @property integer $id (主键)
 * @property integer $goods_id 商品id
 * @property string $goods_name 商品名称
 * @property integer $add_sale 本次增加虚拟销量
 * @property integer $admin_id 操作管理员id
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class GoodsVirtualSaleLog extends BaseModel
{
    protected $connection = 'mysql';

    protected $table = 'goods_virtual_sale_log';

    protected $pk = 'id';
}
