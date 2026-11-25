<?php


namespace app\admin\controller\user;


use app\admin\controller\BaseController;
use app\admin\service\user\AddressService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class AddressController extends BaseController
{
    use CurdController;

    #[Inject]
    protected AddressService $service;
}