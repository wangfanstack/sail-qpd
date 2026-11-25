<?php


namespace app\admin\model\article;

class ArticleType extends \app\common\model\article\ArticleType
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
        return $this->hasOne(ArticleTypeLng::class)->bind(['lang', 'type_name']);
    }
}