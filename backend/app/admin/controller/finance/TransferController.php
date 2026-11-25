<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\TransferService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class TransferController extends BaseController
{
    use CurdController;

    #[Inject]
    protected TransferService $service;

}