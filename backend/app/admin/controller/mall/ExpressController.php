<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\ExpressService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ExpressController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ExpressService $service;

}