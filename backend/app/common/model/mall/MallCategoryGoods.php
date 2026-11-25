<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_category_goods 分类与商品关联表
 * @property integer $id (主键)
 * @property integer $goods_id 商品ID【关联goods表ID】
 * @property integer $category_id 商品分类ID【关联category表ID】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallCategoryGoods extends BaseModel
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
    protected $table = 'mall_category_goods';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
