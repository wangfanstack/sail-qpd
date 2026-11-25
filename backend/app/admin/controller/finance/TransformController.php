<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\TransformService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class TransformController extends BaseController
{
    use CurdController;

    #[Inject]
    protected TransformService $service;

}