<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_collect 商品收藏表
 * @property integer $uid 用户ID(主键)
 * @property integer $goods_id 商品ID(主键)
 * @property integer $create_time 添加时间
 * @property integer $del_time
 */
class MallGoodsCollect extends BaseModel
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
    protected $table = 'mall_goods_collect';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'goods_id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = false;
    
    protected $deleteTime = 'del_time';
    
}
