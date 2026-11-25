<?php


namespace app\admin\model;

use app\admin\model\article\ArticleLng;

class Article extends \app\common\model\Article
{
    public $sort = [
        'sort' => 'desc',
        'id' => 'desc',
    ];
    /**
     * 关联子模型
     * @return \think\model\relation\HasOne
     */
    public function lng()
    {
        return $this->hasOne(ArticleLng::class)->bind(['lang', 'title', 'about', 'content']);
    }
}