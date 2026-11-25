<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_comment_image 商品评价图片
 * @property integer $id ID(主键)
 * @property integer $comment_id 关联goods_comment表ID
 * @property integer $order_id 关联order表ID
 * @property integer $goods_id 关联goods表ID
 * @property string $image 评价图片
 * @property integer $create_time 时间
 */
class MallGoodsCommentImage extends BaseModel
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
    protected $table = 'mall_goods_comment_image';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = false;
    
    protected $deleteTime = false;
    
}
