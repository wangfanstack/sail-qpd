<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/20
 * Time: 9:54
 */

namespace app\admin\service;

use app\common\exceptions\AppException;
use support\Redis;
use Webman\Http\Request;

class AdminTokenService
{
    /**
     * 解析当前请求的token
     * @param \app\common\basic\Request|Request $request
     * @return array|string|null
     */
    public function getRequestToken(\app\common\basic\Request|Request $request)
    {
        $token = request()->session()->get(config('admin.session.token_name', 'Authorization'));
        if (empty($token)) {
            $token = $request->header('Authorization', '');
            if (strpos($token, 'Bearer ') === 0) {
                // 移除 'Bearer '
                $token = substr($token, 7); // 'Bearer ' 长度为 7
            }
            $token = trim($token);
        }
        // 出于安全考虑（避免令牌泄露到访问日志/Referer），不再支持通过 GET 参数 token 传递
        return $token;
    }

    /**
     * 获取TokenKey
     * @param string|null $mark
     * @return string
     */
    public function getTokenKey(string $mark = null)
    {
        return config('admin.redis.admin_info', 'admin_info') . ':' . $mark;
    }

    /**
     * 设置Token信息
     * @param string $token
     * @param array $data
     * @param int $expire
     * @return void
     */
    public function setTokenInfo(string $token, array $data, int $expire = 7200)
    {
        // 记录绑定信息与签发时间，用于重放防护与绝对过期（风险 R4）
        $data['bind'] = $this->buildBind();
        $data['create_time'] = time();
        $key = $this->getTokenKey($token);
        Redis::setEx($key, $expire, json_encode($data));
    }

    /**
     * 生成令牌绑定指纹（User-Agent 必绑，IP 可选）
     */
    protected function buildBind(): string
    {
        $req = request();
        $ua = (string)($req->header('User-Agent', ''));
        $bind = 'ua:' . hash('sha256', $ua);
        if (config('admin.token.bind_ip', false)) {
            $bind .= '|ip:' . hash('sha256', (string)($req->getRealIp() ?? ''));
        }
        return $bind;
    }

    /**
     * 解析Token信息
     * @param string $token
     * @return array
     * @throws AppException
     */
    public function parseToken(string $token)
    {
        $key = $this->getTokenKey($token);
        if (!Redis::exists($key)) {
            throw new AppException('授权凭据不存在');
        }
        $info = json_decode(Redis::get($key), true);
        // 令牌绑定校验（向后兼容：旧令牌未写入 bind 字段则跳过，新登录自动绑定）
        if (isset($info['bind']) && $info['bind'] !== $this->buildBind()) {
            throw new AppException('登录环境已变更，请重新登录');
        }
        // 绝对过期，防止无限滑动续期（风险 R4）
        $maxLifetime = (int)config('admin.token.max_lifetime', 8 * 3600);
        if ($maxLifetime > 0 && isset($info['create_time']) && (time() - (int)$info['create_time']) > $maxLifetime) {
            Redis::del($key);
            throw new AppException('登录已过期，请重新登录');
        }
        return $info;
    }

    /**
     * 续期Token
     * @param string $token
     * @param int $expire
     * @return void
     * @throws AppException
     */
    public function renewalToken(string $token, int $expire = 7200)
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

    public function getCurrentToken()
    {

    }
}