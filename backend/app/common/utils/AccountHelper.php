<?php

namespace app\common\utils;

/**
 * 账号类型智能识别工具
 * 用于统一判断客户端传入的账号是手机号还是邮箱号，
 * 以便后续注册/登录/验证码发送等逻辑按类型分流。
 *
 * 识别规则：
 *  - 手机号：符合中国大陆手机号格式 /^1[3-9]\d{9}$/（不含国际区号分隔符）
 *  - 邮箱：包含 @ 且符合基本邮箱格式
 *  - 其他：未知类型
 */
class AccountHelper
{
    /** 手机号正则（中国大陆 11 位） */
    const MOBILE_REGEX = '/^1[3-9]\d{9}$/';

    /** 邮箱正则（基础格式校验） */
    const EMAIL_REGEX = '/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/';

    const TYPE_MOBILE = 'mobile';
    const TYPE_EMAIL  = 'email';
    const TYPE_UNKNOWN = 'unknown';

    /**
     * 判断是否为手机号
     * @param string|null $account
     * @return bool
     */
    public static function isMobile(?string $account): bool
    {
        if ($account === null || $account === '') {
            return false;
        }
        return (bool) preg_match(self::MOBILE_REGEX, trim($account));
    }

    /**
     * 判断是否为邮箱
     * @param string|null $account
     * @return bool
     */
    public static function isEmail(?string $account): bool
    {
        if ($account === null || $account === '') {
            return false;
        }
        return (bool) preg_match(self::EMAIL_REGEX, trim($account));
    }

    /**
     * 智能识别账号类型
     * 优先识别手机号，其次邮箱，均不匹配返回 unknown。
     * @param string|null $account
     * @return string self::TYPE_MOBILE | self::TYPE_EMAIL | self::TYPE_UNKNOWN
     */
    public static function detectType(?string $account): string
    {
        if (self::isMobile($account)) {
            return self::TYPE_MOBILE;
        }
        if (self::isEmail($account)) {
            return self::TYPE_EMAIL;
        }
        return self::TYPE_UNKNOWN;
    }

    /**
     * 是否为合法的账号（手机号或邮箱）
     * @param string|null $account
     * @return bool
     */
    public static function isValidAccount(?string $account): bool
    {
        return self::detectType($account) !== self::TYPE_UNKNOWN;
    }
}
