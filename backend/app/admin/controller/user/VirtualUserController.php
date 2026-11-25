<?php

namespace app\admin\controller\user;

use app\admin\controller\BaseController;
use app\admin\service\user\VirtualUserService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

/**
 * 虚拟用户列表（后台管理）
 */
class VirtualUserController extends BaseController
{
    use CurdController;

    #[Inject]
    protected VirtualUserService $service;
}
