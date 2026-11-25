<?php


namespace app\admin\controller;

use app\admin\service\PictureService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class PictureController extends BaseController
{
    use CurdController;

    #[Inject]
    protected PictureService $service;
}