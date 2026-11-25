<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_category_home_bind 首页分类绑定的商品分类
 * @property integer $category_home_id 首页分类ID【关联category_home表ID】
 * @property integer $b_type 关联类型【0分类、1商品】
 * @property integer $bind_id 关联分类/商品ID，对应category/goods表的id
 * @property integer $update_time 
 * @property integer $del_time
 */
class MallCategoryHomeBind extends BaseModel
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
    protected $table = 'mall_category_home_bind';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    protected $updateTime = 'update_time';

    protected $deleteTime = 'del_time';
}
