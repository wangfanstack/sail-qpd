<?php

namespace app\common\model\article;

use app\common\model\BaseModel;

/**
 * article_type_lng 资讯公告类型多语言表
 * @property string $lang 语言(主键)
 * @property integer $type_id 关联类型ID【关联article_tyle表ID】(主键)
 * @property string $type_name 公告类型
 */
class ArticleTypeLng extends BaseModel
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
    protected $table = 'article_type_lng';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'type_id';
    
    protected $createTime = false;
    
    protected $updateTime = false;
    
    protected $deleteTime = false;
    
}
