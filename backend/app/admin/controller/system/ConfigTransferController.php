<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\ConfigTransferService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ConfigTransferController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ConfigTransferService $service;
}