<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\RateService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class RateController extends BaseController
{
    use CurdController;


    #[Inject]
    protected RateService $service;

}