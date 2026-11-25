<?php
/**
 * 汇付通道准入闸门（开关 / 灰度 / 限额）
 *
 * 单一实现，供「提现方式列表」与「提现受理」两处共用：
 *   列表：不通过则不展示 pay_type=6
 *   受理：不通过则拒绝（防旧版 APP 直接提交）
 *
 * 配置键（驼峰，sysConfig('huifu') 去掉前缀）：
 *   withdrawEnable   1=开启
 *   withdrawRatio    0~100，按 uid % 100 命中
 *   withdrawWhiteUids 逗号分隔，命中即视为灰度内（优先于比例）
 *   singleLimit / dailyLimit  单位元，字符串金额比较
 */

namespace app\common\service\huifu;

use think\facade\Db;

class HuifuGate
{
    /** 汇付通道的 pay_type */
    public const PAY_TYPE = 6;

    /** 配置（剥离 huifu_ 前缀） */
    public static function config(): array
    {
        $raw = sysConfig('huifu') ?: [];
        $out = [];
        foreach ($raw as $k => $v) {
            $out[str_replace('huifu_', '', (string)$k)] = $v;
        }
        return $out;
    }

    /** 开关 + 灰度 */
    public static function enabled(int $uid): bool
    {
        $cfg = self::config();
        if ((int)($cfg['withdrawEnable'] ?? 0) !== 1) {
            return false;
        }

        $white = trim((string)($cfg['withdrawWhiteUids'] ?? ''));
        if ($white !== '') {
            $list = array_filter(array_map('intval', preg_split('/[,\s]+/', $white)));
            if (in_array($uid, $list, true)) {
                return true;
            }
        }

        $ratio = (int)($cfg['withdrawRatio'] ?? 0);
        return $ratio > 0 && ($uid % 100) < $ratio;
    }

    /**
     * 通道限额（平台侧限额已在受理链前段校验，此处只判通道额度）
     *
     * @param string $finish 到账金额（元）
     */
    public static function limitOk(int $uid, string $finish): bool
    {
        $cfg = self::config();

        $single = (string)($cfg['singleLimit'] ?? '');
        if ($single !== '' && comp($finish, $single) === 1) {
            return false;
        }

        $daily = (string)($cfg['dailyLimit'] ?? '');
        if ($daily !== '') {
            $today = strtotime(date('Y-m-d') . ' 00:00:00') * 1000;
            $sum = Db::table('finance_withdraw')
                ->where('uid', $uid)
                ->where('channel', 'huifu')
                ->where('post_time', '>=', $today)
                ->where('active', '<>', 2)      // 审核失败已退回的不计入
                ->whereNull('del_time')
                ->sum('finish');
            if (comp(add((string)$sum, $finish), $daily) === 1) {
                return false;
            }
        }

        return true;
    }
}
