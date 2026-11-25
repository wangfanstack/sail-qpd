<?php


namespace app\api\controller\user;

use app\api\controller\BaseController;
use app\api\service\user\SignQualificationService;
use DI\Attribute\Inject;

class SignQualificationController extends BaseController
{
    #[Inject]
    protected SignQualificationService $service;

    public function sendSign()
    {
        $uid = $this->userId;
        $result = $this->service->signNow($uid);
        $this->result($result);
    }


}