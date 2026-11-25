<?php


namespace app\common\service;

use app\common\model\SMSDxb;
use support\Redis;

class SMSService
{
    protected string $mobile;
    protected int $expire = 15; //有效期（分钟）
    protected string $keyName = 'MobileSMSCode';
    /** 单手机号每日最多发送条数，防止高频重发造成短信轰炸与资损 */
    const DAY_LIMIT = 15;
    public function __construct($_mobile)
    {
        if (!is_string($_mobile) || !preg_match('/^1[3-9]\d{9}$/', $_mobile)) {
            throw new \InvalidArgumentException('无效的手机号');
        }
        $this->mobile = $_mobile;
    }

    public function send()
    {
        // 单值读取（传数组时返回值形态不稳定），0 视为关闭
        $smsStatus = (int)sysConfig('switch', 'code_sms');
        if ($smsStatus === 0) {
            return res()->fail('手机验证码未启用');
        }
        $codeJson = Redis::hGet($this->keyName, $this->mobile);
        $codeArr = json_decode($codeJson, true);
        if ($codeArr) {
            if (!empty($codeArr['time']) && $codeArr['time'] > time()) {
                return res()->fail('请稍后再获取验证码'); // 60秒倒计时拦截，防短信轰炸
            }
        }
        // 单手机号每日发送上限：放开「有效期内不可重发」后必须有总量兜底，防止短信轰炸与资损
        $dayKey = $this->keyName . ':day:' . $this->mobile;
        if ((int)Redis::get($dayKey) >= self::DAY_LIMIT) {
            return res()->fail('今日验证码获取次数已达上限，请明日再试');
        }
        $code = random_int(100000, 999999);
        if($smsStatus == 1){ //阿里云
            //$result = SMSAly::postSend($mobile, 0, $code);
            return res()->fail('阿里云短信未启用');
        }elseif ($smsStatus == 2){ //短信宝
            $result = (new SMSDxb())->postSend($this->mobile, $code);
        }elseif ($smsStatus == 3) { //壹通短信
            //$result = SMSYitd::postSend($mobile, 0, $code);
            return res()->fail('壹通短信未启用');
        }else {
            return res()->fail('无效的手机验证码类型');
        }
        if ($result) {
            $phone_code = md5($code . $this->mobile);
            $phone_time = time() + 60; //倒计时时间
            $expire = time() + $this->expire * 60; //过期时间
            //保存发送短信记录
            $CodeArr = [
                'code'=>$phone_code,
                'expire'=>$expire,
                'time'=>$phone_time
            ];
            Redis::hSet($this->keyName, $this->mobile, json_encode($CodeArr));
            Redis::incr($dayKey);
            Redis::expireAt($dayKey, strtotime(date('Y-m-d 23:59:59')));
            return res()->success(null,'发送成功');
        } else {
            return res()->fail('发送失败');
        }
    }

    /**
     * @param $code
     * @return CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function checkCode($code)
    {
        $smsStatus = (int)sysConfig('switch', 'code_sms');
        if ($smsStatus === 0) {
            return res()->success(null, '验证成功');
        }
        $codeJson = Redis::hGet($this->keyName, $this->mobile);
        $codeArr = json_decode($codeJson, true);
        $sign = md5($code . $this->mobile);
        if (!$codeArr || $codeArr['expire'] < time()) {
            return res()->fail('手机验证码已过期'); //手机验证码未获取
        }
        if ($sign == $codeArr['code']) {
            Redis::hDel($this->keyName, $this->mobile);
            return res()->success(null,'验证成功');
        } else {
            return res()->fail('手机验证码输入不正确');
        }
    }
}