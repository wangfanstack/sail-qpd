<?php

namespace app\api\model\article;

use app\common\model\article\ArticleRead as CArticleRead;
use support\Log;

class ArticleRead extends CArticleRead
{
    /**
     * 设置已读
     * @param $uid
     * @param $id
     * @return void
     */
    public function setArticleRead($uid, $id):int
    {
        $data = [];
        $data['uid']                = $uid;
        $data['article_id']         = $id;
        return $this->insertAuto($data);
    }
}