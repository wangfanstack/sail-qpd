<?php

namespace app\admin\controller\user;

use app\admin\controller\BaseController;
use app\admin\traits\CurdController;
use app\admin\service\user\UpgradeService;
use DI\Attribute\Inject;

class UpgradeController extends BaseController
{
    use CurdController;

    #[Inject]
    protected UpgradeService $service;
}