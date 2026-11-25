<?php

namespace app\common\model\article;

use app\common\model\BaseModel;

/**
 * article_type 公告类型表
 * @property integer $id (主键)
 * @property string $type_name 公告类型
 * @property integer $create_time 添加时间
 * @property integer $update_time 修改时间
 * @property integer $del_time 删除时间(0未删除)
 */
class ArticleType extends BaseModel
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
    protected $table = 'article_type';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
