<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\ConfigWithdrawService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ConfigWithdrawController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ConfigWithdrawService $service;
}