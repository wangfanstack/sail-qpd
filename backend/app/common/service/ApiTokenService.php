<?php


namespace app\common\service;

use app\common\exceptions\AppException;
use app\common\model\user\UserLoginLog;
use support\Redis;
use Webman\Http\Request;

class ApiTokenService
{
    /**
     * 解析当前请求的token
     * @param \app\common\basic\Request|Request $request
     * @return array|string|null
     */
    public function getRequestToken(\app\common\basic\Request|Request $request)
    {
        $token = $request->header('Authorization', '');
        if (strpos($token, 'Bearer ') === 0) {
            // 移除 'Bearer '
            $token = substr($token, 7); // 'Bearer ' 长度为 7
        }
        $token = trim($token);
        if (empty($token)) {
            $token = trim(ltrim($request->get('token', '')));
        }
        return $token;
    }

    /**
     * 获取TokenKey
     * @param string|null $mark
     * @return string
     */
    public function getTokenKey(string $mark = null)
    {
        return config('api.redis.user_info', 'user_info') . ':' . $mark;
    }

    /**
     * 设置Token信息
     * @param string $token
     * @param array $data
     * @param int $expire
     * @return void
     */
    public function setTokenInfo(string $token, array $data, int $expire = 86400 )
    {
        $key = $this->getTokenKey($token);
        Redis::setEx($key, $expire, json_encode($data));
    }

    /**
     * 解析Token信息
     * @param string $token
     * @return array
     * @throws AppException
     */
    public function parseToken(string $token, $isAuth = true)
    {
        $key = $this->getTokenKey($token);
        if (!Redis::exists($key)) {
            if($isAuth) {
                throw new AppException('授权凭据不存在或已过期，请重新登录', 10000);
            }else{
                return [];
            }
        }
        $info = Redis::get($key);
        return json_decode($info, true);
    }

    /**
     * 续期Token
     * @param string $token
     * @param int $expire
     * @return void
     * @throws AppException
     */
    public function renewalToken(string $token, int $expire = 604800)
    {
        $key = $this->getTokenKey($token);
        if (Redis::exists($key)) {
            $res = Redis::ttl($key);
            if ($res <= 0) {
                throw new AppException('token续期失败');
            }
            Redis::expire($key, $expire);
        }
    }

    /**
     * 删除
     * @param string $token
     * @return int
     */
    public function delToken(string $token)
    {
        $key = $this->getTokenKey($token);
        return Redis::del($key);
    }

    /**
     * 冻结强退用户登录
     * @param $uid
     * @return void
     */
    public function exitByFreezeUid($uid)
    {
        //退出用户登录状态
        $tokenArr = (new UserLoginLog())->where('login_id', $uid)->where('active', 0)->column('token');
        $deletedCount = 0;
        foreach ($tokenArr as $token) {
            $deletedCount += $this->delToken($token);
        }
        if (!empty($tokenArr)) {
            $data['active'] = 3;
            $data['exit_time'] = msectime();
            $where[] = ['token', 'in', $tokenArr];
            (new UserLoginLog())->where($where)->save($data);
        }
        // 双重防线：写入 Redis 踢出标记，TLL 7天，防止 Redis Token 删除失败导致用户仍可通过认证
        Redis::setEx($this->getKickedKey($uid), 604800, time());
    }

    /**
     * 获取用户踢出标记 Redis Key
     * @param $uid
     * @return string
     */
    public function getKickedKey($uid): string
    {
        return 'user_kicked:' . $uid;
    }

    /**
     * 清除踢出标记（登录成功后调用）
     * @param $uid
     * @return int
     */
    public function clearKickedFlag($uid)
    {
        return Redis::del($this->getKickedKey($uid));
    }
}