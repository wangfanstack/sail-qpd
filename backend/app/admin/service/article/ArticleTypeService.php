<?php


namespace app\admin\service\article;

use app\admin\model\article\ArticleType;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class ArticleTypeService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->isPage = false;
        $this->allowModifyFields = ['sort'];
        $this->model = new ArticleType();
    }
}