<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_history 商品访问历史
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $goods_id 关联goods表ID
 * @property integer $times 访问次数
 * @property integer $create_time
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallGoodsHistory extends BaseModel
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
    protected $table = 'mall_goods_history';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
