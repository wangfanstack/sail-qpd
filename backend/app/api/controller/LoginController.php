<?php
declare (strict_types=1);

namespace app\api\controller;

use app\api\service\ApiService;
use app\common\service\ApiTokenService;
use DI\Attribute\Inject;

class LoginController extends BaseController
{
    #[Inject]
    protected ApiService $service;

    public function index()
    {
        $post = $this->request->post();
        $rule = [
            'username|账号' => 'require|account',
            'password|登录密码' => 'require|regex:/^(?![0-9]+$)(?![a-zA-Z]+$)[0-9A-Za-z]{8,16}$/'
        ];
        $this->validate($post, $rule);
        $result = $this->service->login($post['username'], $post['password']);
        $this->result($result);
    }

    public function logout(ApiTokenService $apiTokenService)
    {
        $result = $this->service->logout($apiTokenService->getRequestToken($this->request));
        $this->result($result);
    }

}