<?php


namespace app\common\model;

class SMSDxb
{
    /**
     * 发送短信
     * @param $mobile
     * @param $code
     * @return bool
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function postSend($mobile, $code)
    {
        $config = sysConfig('sms');
        $user = $config['account']; //短信平台账号
        $pass = $config['pwd']; //短信平台密码
        $autograph = $config['sign']; //短信签名
        $content = '【' . $autograph . '】' . str_replace('{code}', $code, $config['content']);
        $smsapi = "http://api.smsbao.com/sms?";
        $sendurl = $smsapi . "u=" . $user . "&p=" . $pass . "&m=" . $mobile . "&c=" . urlencode($content);
        $result = file_get_contents($sendurl);
        if ($result == 0) {//发送成功标识
            return true;
        }
        return false;
    }
}