<?php


namespace app\admin\controller\user;

use app\admin\controller\BaseController;
use app\admin\service\user\SignRecordsService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class SignRecordsController extends BaseController
{
    use CurdController;

    #[Inject]
    protected SignRecordsService $service;
}