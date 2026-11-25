<?php

namespace app\common\model\article;

use app\common\model\BaseModel;

/**
 * article_read 公告、消息已读表
 * @property integer $id (主键)
 * @property integer $uid 
 * @property integer $article_id 关联article表的id
 * @property integer $create_time 阅读时间
 * @property integer $del_time 删除时间(0未删除)
 */
class ArticleRead extends BaseModel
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
    protected $table = 'article_read';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
