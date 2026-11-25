<?php

namespace app\common\model\article;

use app\common\model\BaseModel;

/**
 * article_lng 公告资讯多语言详情表
 * @property integer $id (主键)
 * @property integer $article_id 关联article表的id
 * @property string $lang 语言类型
 * @property string $title 文章标题
 * @property string $title_img 标题图片
 * @property string $about 简介
 * @property mixed $content 详情
 * @property integer $del_time 删除时间(0未删除)
 */
class ArticleLng extends BaseModel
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
    protected $table = 'article_lng';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

}
