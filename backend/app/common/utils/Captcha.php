<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/18
 * Time: 15:14
 */

namespace app\common\utils;

use support\Redis;
use Webman\Captcha\CaptchaBuilder;
use Webman\Captcha\PhraseBuilder;

class Captcha
{
    private $CACHE_KEY = 'captcha';

    private $length = 4;
    private $chars = '0123456789abcefghjkmnopqrstuvwxyz';

    public function __construct($length = null, $chars = null)
    {
        if ($length) {
            $this->length = $length;
        }
        if ($chars) {
            $this->chars = $chars;
        }
    }

    private function getKey($phrase, $mark = '')
    {
        return $this->CACHE_KEY . ':' . implode('_', array_filter([$phrase, $mark]));
    }

    /**
     * 生成
     * @param string $mark 标识
     * @return CaptchaBuilder
     */
    public function make(string $mark = ''): CaptchaBuilder
    {
        $phrase = new PhraseBuilder($this->length, $this->chars);
        // 初始化验证码类
        $builder = new CaptchaBuilder(null, $phrase);
        // 生成验证码
        $builder->build();
        // 获取验证码值
        $phrase = $builder->getPhrase();
        // 储存到redis
        Redis::setEx($this->getKey($phrase, $mark), 60, 1);
        // 获得验证码图片二进制数据
        return $builder;
    }

    /**
     * @param string $phrase 值
     * @param string $mark 标识
     * @return int
     */
    public function check(string $phrase, string $mark = '')
    {
        $key = $this->getKey($phrase, $mark);
        // 判断是否存在
        $state = Redis::exists($key);
        if ($state) {
            // 将其移除
            Redis::del($key);
        }
        return boolval($state);
    }

}