<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_category_home 首页分类
 * @property integer $id ID(主键)
 * @property string $name 分类标题
 * @property string $subtitle 分类副标题
 * @property string $icon 分类标
 * @property integer $sort 排序
 * @property integer $update_time 
 * @property integer $del_time
 */
class MallCategoryHome extends BaseModel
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
    protected $table = 'mall_category_home';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = false;
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = 'del_time';
    
}
