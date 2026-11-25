<?php


namespace app\api\controller;

use app\api\service\user\SignQualificationService;
use DI\Attribute\Inject;

class SignController extends BaseController
{
    #[Inject]
    protected SignQualificationService $service;

    public function info()
    {
        $result = $this->service->getSignInfo($this->userId);
        $this->result($result);
    }

    public function signList()
    {
        $uid = $this->userId;
        $get = $this->request->get();
        $page = $get['page'] ?: 1;
        $limit = $get['limit'] ?: 20;

        $result = $this->service->getSignRecord($uid, $page, $limit);
        $this->result($result);
    }

    public function getQrcode()
    {
        $result = $this->service->getSignQrcode($this->userId);
        $this->result($result);
    }

    public function checkSignQrcode()
    {
        $post =$this->request->postMore(['qrcode']);
        if(empty($post['qrcode'])){
            $this->result([], -1, '二维码不能为空');
        }
        $qrcode = $post['qrcode'];
        $result = $this->service->checkSignQrcode($this->userId, $qrcode);
        $this->result($result);
    }
}