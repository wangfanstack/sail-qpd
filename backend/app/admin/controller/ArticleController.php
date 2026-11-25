<?php


namespace app\admin\controller;

use app\admin\service\ArticleService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ArticleController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ArticleService $service;
}