<?php
declare (strict_types=1);

namespace app\admin\controller;

use app\admin\service\AdminService;
use app\admin\service\AdminTokenService;
use app\common\utils\Captcha;
use DI\Attribute\Inject;

class LoginController extends BaseController
{
    #[Inject]
    protected AdminService $service;

    public function index()
    {
        if ($this->request->isAjax()) {
            $captcha = sysConfig('switch', 'verifyCode');
            $post = $this->request->post();
            $rule = [
                'username|用户名' => 'require',
                'password|密码' => 'require',
            ];
            $captcha == 1 && $rule['vercode|验证码'] = 'require|captcha';
            $this->validate($post, $rule);
            $result = $this->service->login($post['username'], $post['password']);
            $this->result($result);
        }
        $this->assign('captcha', sysConfig('switch', 'verifyCode'));
        return $this->fetch();
    }

    public function logout(AdminTokenService $adminTokenService)
    {
        $result = $this->service->logout($adminTokenService->getRequestToken($this->request));
        if ($result->isSuccess()) {
            $result->attr('url', route('login'));
        }
        $this->result($result);
    }

    /**
     * 输出验证码图像
     */
    public function captcha()
    {
        $cap = new Captcha();
        return response($cap->make()->get(), 200, ['Content-Type' => 'image/jpeg']);
    }
}