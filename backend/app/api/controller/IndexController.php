<?php


namespace app\api\controller;


use app\api\service\IndexService;
use DI\Attribute\Inject;

class IndexController extends BaseController
{

    #[Inject]
    protected IndexService $service;

    public function getCaptcha() {
        $data = $this->request->getMore(['uuid']);
        $result = $this->service->getCaptcha($data['uuid']);
        $this->result($result);
    }

    public function checkCaptcha() {
        $data = $this->request->getMore(['uuid','code']);
        $result = $this->service->checkCaptcha($data['uuid'], $data['code']);
        $this->result($result);
    }

    /**
     * 发送验证码（手机号或邮箱）
     * 根据传入账号类型自动识别并走短信或邮件通道，
     * 请求参数名保持为 mobile（兼容前端），实际可传手机号或邮箱。
     * @return void
     */
    public function sendSms()
    {
        $account = $this->request->get('mobile');
        // 验证账号为手机号或邮箱
        $rule = [
            'mobile|账号' => 'require|account',
        ];
        $data['mobile'] = $account;
        $this->validate($data, $rule);

        if (\app\common\utils\AccountHelper::isEmail($account)) {
            $result = emailSend($account)->send();
        } else {
            $result = mobileSms($account)->send();
        }
        $this->result($result);
    }

    public function getLink()
    {
        $result = $this->service->getLink();
        $this->result($result);
    }

    /**
     * 首页分类
     */
    public function homeCategory()
    {
        $result = $this->service->getHomeCategory();
        $this->result($result);
    }
}