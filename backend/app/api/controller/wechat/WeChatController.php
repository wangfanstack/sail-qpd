<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/31
 * Time: 11:12
 */

namespace app\api\controller\wechat;

use app\api\controller\BaseController;
use app\api\service\wechat\WeChatOfficialAccountService;
use DI\Attribute\Inject;
use EasyWeChat\Kernel\Exceptions\InvalidConfigException;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class WeChatController extends BaseController
{

    #[Inject]
    protected WeChatOfficialAccountService $service;

    /**
     * 微信公众号登录
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws InvalidConfigException
     */
    public function officialAccountAuth()
    {
        $code = $this->request->get('code');
        $recode = $this->request->get('recode');
        $rule = [
            'code|凭据' => 'require',
        ];
        $this->validate(['code' => $code], $rule);
        $result = $this->service->login($code, $recode);
        $this->result($result);
    }
}