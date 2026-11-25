<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/30
 * Time: 15:39
 */

namespace app\api\service\wechat;

use app\api\model\user\UserWx;
use app\common\exceptions\AppException;
use app\common\model\user\UserLoginLog;
use app\common\model\Users;
use app\common\service\ApiTokenService;
use app\common\service\CHttpResponse;
use app\common\service\user\UserPlatformService;
use app\common\service\weChat\WechatService;
use EasyWeChat\Kernel\Exceptions\InvalidConfigException;
use EasyWeChat\OfficialAccount\Application;
use Overtrue\Socialite\Exceptions\AuthorizeFailedException;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use think\helper\Str;

class WeChatOfficialAccountService
{
    /**
     * 微信登录（自动注册用户）
     * @param string $code
     * @param string|null $recode
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws InvalidConfigException
     * @throws ModelNotFoundException
     */
    public function login(string $code, string $recode = null)
    {
        $wechatService = new WechatService();
        $app = $wechatService->officialAccount();
        try {
            $oauth = $app->oauth;
            $wxUser = $oauth->userFromCode($code);
        } catch (AuthorizeFailedException|\Exception $exception) {
            setErrLog($exception);
            return res()->fail('微信授权失败');
        }

        $openId = $wxUser->getId();
        if (is_null($openId)) {
            $userData = $wxUser->toArray();
            $openId = $userData['token_response']['openid'];
        }

        $model = new UserWx();
        $info = $model->where('openid', $openId)->find();
        if (empty($info)) {
            $userInfo = $this->makeUser($openId, $app, $recode);
            if ($userInfo === false) {
                return res()->fail('平台注册用户失败');
            }
            $userInfo->nick_name = $wxUser->getNickname();
            $userInfo->head_img = $wxUser->getAvatar();
            $userInfo->save();
        } else {
            $userInfo = $info->user()->find();
            if (empty($userInfo)) {
                $userInfo = $this->makeUser($openId, $app, $recode);
                if ($userInfo === false) {
                    return res()->fail('平台注册用户失败');
                }
                $userInfo->nick_name = $wxUser->getNickname();
                $userInfo->head_img = $wxUser->getAvatar();
                $userInfo->save();

                // 因为重新生成了用户 需要 重新绑定openid
                $info->uid = $userInfo['id'];
                $info->save();
            }
        }

        if ($userInfo['status'] == 0) {
            return res()->fail('当前用户已禁用');
        }

        $token = base64_encode(Str::random(32));
        //写入登录记录
        $logData = [
            'login_id' => $userInfo['id'],
            'login_code' => $userInfo['username'],
            'login_ip' => request()->getRealIp(),
            'expire' => 12 * 60 * 60, //有效期时间(秒)
            'last_login_time' => $userInfo['login_time'],
            'last_login_ip' => $userInfo['login_ip'],
            'token' => $token,
        ];
        $data = [
            'login_ip' => request()->getRealIp(),
            'login_time' => msectime(),
        ];
        try {
            Db::transaction(function () use ($userInfo, $logData, $data) {
                $log_id = (new UserLoginLog())->insertAuto($logData);
                if (!$log_id) {
                    throw new AppException('写入用户登录日志失败');
                }
                $userModel = new Users();
                $result = $userModel->where('id', $userInfo['id'])->save($data);
                if (!$result) {
                    throw new AppException('更新用户登录信息失败');
                }
            });
        } catch (\Throwable $e) {
            setErrLog($e);
            return res()->fail('登录异常');
        }

        $users = array(
            'id' => $userInfo['id'],
            'username' => $userInfo['username'],
            'mobile' => $userInfo['mobile'],
            'email' => $userInfo['email'],
            'nick_name' => $userInfo['nick_name'],
            'token' => $token,
            'expire' => $logData['expire'],
            'last_login_ip' => $logData['last_login_ip'],
            'last_login_time' => formatTime($logData['last_login_time'])
        );
        (new ApiTokenService())->setTokenInfo($token, $users);
        return res()->success(['token' => $token]);
    }

    /**
     * @param $openId
     * @param Application|null $app
     * @param string|null $recode
     * @return Users|false
     * @throws DataNotFoundException
     * @throws DbException
     * @throws InvalidConfigException
     * @throws ModelNotFoundException
     */
    private function makeUser($openId, Application $app = null, string $recode = null)
    {
        if (is_null($app)) {
            $wechatService = new WechatService();
            $app = $wechatService->officialAccount();
        }

        $reg = userReg();
        if ($recode) {
            $reg->invCode($recode);
        }

        $res = $reg->put(Str::random(8));
        if ($res->isFail()) {
            return false;
        }
        $res = $res->getData();
        $userInfo = user($res['uid'])->info();

        $userPlatForm = new UserPlatformService('wx');
        $userPlatForm->bind($userInfo['id'], $openId);

        $wxUserInfo = $app->user->get($openId);
        $userPlatForm->getUser()->save(['subscribe' => $wxUserInfo['subscribe']]);

        return $userInfo;
    }
}