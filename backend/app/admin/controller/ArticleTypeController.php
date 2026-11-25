<?php


namespace app\admin\controller;

use app\admin\service\article\ArticleTypeService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ArticleTypeController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ArticleTypeService $service;
}