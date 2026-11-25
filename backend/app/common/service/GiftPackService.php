<?php

namespace app\common\service;

use app\common\model\mall\MallGoodsSku;
use app\common\model\user\UserTotal;
use app\common\model\Users;
use app\common\service\SystemService;
use support\Redis;

/**
 * 礼包佣金基数服务
 * 规则（PV口径）：
 *  - 系统最大礼包PV：取所有"参与烧伤"的礼包商品（mall_goods.is_gift=1，含商品礼包与算力礼包）sku 的 pv 最大值，作为烧伤封顶上限；
 *  - 已晋升分销员/老板（level>0）不参与烧伤，全额发放；
 *  - 系统最大礼包PV <= 0（无参与烧伤商品）视为不设上限，全额发放；
 *  - 拿奖用户累计已购礼包PV >= 系统最大礼包PV 不烧伤，全额发放；
 *  - 否则烧伤：推广佣金/增量佣金统一按 min(拿奖用户累计已购礼包PV, 本次订单PV) 为基数，
 *              入账金额 = 原始奖金 × 基数 / 本次订单PV。
 *  数据来源为参与烧伤的商品（关联 mall_goods_sku 查询），不依赖任何配置项。
 */
class GiftPackService
{
    /** 进程内短缓存：系统最大礼包PV（值 + 取数时间戳，防止常驻队列进程长期不刷新） */
    private static ?array $maxGiftPvCache = null; // ['value' => float, 'time' => int]

    /** 进程内短缓存有效期（秒）：商品调整后最多延迟 1 分钟生效 */
    private const MAX_GIFT_PV_TTL = 60;

    /**
     * 系统最大礼包PV（烧伤封顶上限）
     * 取所有上架且未删除的"参与烧伤"礼包商品（mall_goods.is_gift=1，商品礼包/算力礼包统一标识）
     * 对应 sku 的 pv 最大值。旧 type∈[2,3] 判定在商品类型重构后已失效（礼包迁为 type=0 + is_gift=1）。
     * 无对应商品时返回 0（调用方据此跳过基数计算）。
     * 结果采用双层缓存：进程内带时间戳短缓存 + Redis（有效期 1 小时，降低数据库查询频率）。
     * @return float
     */
    public function getGiftBaseCap(): float
    {
        $now = time();
        // 进程内短缓存：带时间戳，常驻队列进程最长 TTL 秒后重新取值，避免商品调整后长期使用旧值
        if (self::$maxGiftPvCache !== null && ($now - self::$maxGiftPvCache['time']) < self::MAX_GIFT_PV_TTL) {
            return self::$maxGiftPvCache['value'];
        }
        $cacheKey = 'gift_pack:max_gift_pv';
        $cached = Redis::get($cacheKey);
        if ($cached !== false && $cached !== null && $cached !== '') {
            self::$maxGiftPvCache = ['value' => (float)$cached, 'time' => $now];
            return (float)$cached;
        }
        $max = (new MallGoodsSku())
            ->alias('sku')
            ->join(['mall_goods' => 'g'], 'g.id = sku.goods_id')
            ->where('g.is_gift', 1)
            ->where('g.status', 1)
            ->whereNull('g.del_time')
            ->whereNull('sku.del_time')
            ->max('sku.pv');
        $value = (float)($max ?? 0);
        self::$maxGiftPvCache = ['value' => $value, 'time' => $now];
        // 缓存 1 小时（3600 秒），避免高频查询商品表
        Redis::setEx($cacheKey, 3600, (string)$value);
        return $value;
    }

    /**
     * 用户累计已购礼包PV（含复购）
     * @param int $uid 用户id
     * @return float
     */
    public function getGiftAmount(int $uid): float
    {
        $row = (new UserTotal())->where('uid', $uid)->field('gift_amount')->find();
        return $row ? (float)$row['gift_amount'] : 0.0;
    }

    /**
     * 是否"0 元未购礼包"态（用于拿奖烧伤等效 PV 兜底）
     *
     * 口径：`users.is_zero_distributor = 1` **且** `users.level_v = 0`
     *（已绑定邀请人但尚未购买礼包）。
     *
     * 说明（2026-10-16 调整）：**B 路径（先签后购）升级中**用户 `is_zero_distributor=1`
     * 但 `level_v>=1`（已购礼包落位、未完成入驻注册），按**正式分销员标准**结算——
     * 其真实 `gift_amount` 已累加，不再按 `zero_burn_pv` 等效，故本判定必须同时要求 `level_v=0`。
     *
     * 调用侧（calcCreditAmount）仅对"0 元未购礼包"使用 `zero_burn_pv` 等效其已购礼包PV；
     * 购礼包落位（`level_v>=1`）或注册完成（`is_zero_distributor` 清零）后均按真实 `gift_amount` 计算。
     *
     * @param int $uid
     * @return bool
     */
    private function isZeroUnupgraded(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $row = (new Users())->where('id', $uid)
            ->whereNull('del_time')
            ->field('is_zero_distributor,level_v')->find();
        if (empty($row)) {
            return false;
        }
        return (int)($row['is_zero_distributor'] ?? 0) === 1
            && (int)($row['level_v'] ?? 0) === 0;
    }

    /**
     * 计算可入账金额（礼包等级烧伤，新规则）
     * 规则：
     *  - level > 0（已晋升分销员/老板）：直接返回原始奖金数额（不参与烧伤）；
     *  - 系统最大礼包PV <= 0（无参与烧伤商品）：视为不设上限，全额发放；
     *  - 0 元未购礼包（is_zero_distributor=1 且 level_v=0）：累计已购礼包PV 等效取
     *    配置 zero_burn_pv（默认 88.99）；B 路径升级中（level_v>=1）不适用，按真实 gift_amount；
     *  - 拿奖用户累计已购礼包PV >= 系统最大礼包PV：全额发放（已购最大规格礼包视为顶级）；
     *  - 否则烧伤：基数 = min(累计已购礼包PV, 本次订单PV)，入账金额 = 原始奖金 × 基数 / 本次订单PV。
     * 需在佣金入账前调用，作用于实际入账余额金额。
     * @param int $uid 领奖用户ID
     * @param int $level 用户 level 值（>0 视为已晋升）
     * @param float $rawBonus 原始奖金数额
     * @param float $orderPv 本次订单PV（烧伤基数上限；<=0 时按 累计已购礼包PV/系统最大礼包PV 比值兜底）
     * @return float 可入账金额
     */
    public function calcCreditAmount(int $uid, int $level, float $rawBonus, float $orderPv = 0): float
    {
        if ($rawBonus <= 0) {
            return 0.0;
        }
        if ($level > 0) {
            // 已晋升分销员/老板不参与烧伤，全额发放
            return $rawBonus;
        }
        $cap = $this->getGiftBaseCap();
        if ($cap <= 0) {
            // 无参与烧伤商品（系统最大礼包PV<=0）：视为不设上限，全额发放
            return $rawBonus;
        }
        $gift = $this->getGiftAmount($uid);
        // 0 元未购礼包拿奖按 0 元烧伤口径：其"累计已购礼包PV"等效固定为配置值 zero_burn_pv
        //（默认 88.99 = 大礼包 8899 × 1%，N3 已确认），与其真实已购礼包PV（0）无关；
        // 实现上不写 user_total.gift_amount 真实数据，仅在计算时取等效值。
        // 2026-10-16 调整：仅"0 元未购礼包"（level_v=0）命中本分支；
        // B 路径升级中（is_zero=1 且 level_v>=1，已购礼包落位未注册）改按正式标准——
        // 其真实 gift_amount 已累加（>=cap → 全额），不再等效；注册完成后 is_zero 清零同样恢复真实口径。
        if ($this->isZeroUnupgraded($uid)) {
            $bonusCfg = sysConfig('bonus');
            $zeroBurnPv = is_array($bonusCfg) ? (float)($bonusCfg['zero_burn_pv'] ?? 88.99) : 88.99;
            if ($zeroBurnPv > 0) {
                $gift = $zeroBurnPv;
            }
        }
        if ($gift >= $cap) {
            // 累计已购礼包PV 达到系统最大礼包PV：全额发放
            return $rawBonus;
        }
        if ($orderPv <= 0) {
            // 无订单PV上下文（兜底）：按 累计已购礼包PV / 系统最大礼包PV 比值缩水
            return mul($rawBonus, $gift / $cap, 2);
        }
        // 烧伤基数 = min(累计已购礼包PV, 本次订单PV)，入账金额 = 原始奖金 × 基数 / 订单PV
        $base = min($gift, $orderPv);
        if ($base <= 0) {
            return 0.0;
        }
        return mul($rawBonus, $base / $orderPv, 2);
    }

    /**
     * 计算礼包订金/尾款金额（下单时锁定，避免二次随机）
     * 订金 = finish × 随机百分比(min%~max%)，按 gift_deposit_round 取整；
     * 尾款 = finish - 订金；订金不超过 finish（兜底）。
     * @param float $finish 订单实付金额
     * @return array ['deposit'=>float, 'balance'=>float]
     */
    public function calcDeposit(float $finish): array
    {
        $finish = (float)$finish;
        if ($finish <= 0) {
            return ['deposit' => 0.0, 'balance' => 0.0];
        }
        // 注意：getConfig() 多参返回数字索引数组（phpredis hmget 会 array_values），不能按字段名取；
        // 这里逐项读取单值，避免取值恒为默认值
        $service = new SystemService();
        $min = (int)$service->getConfig('gift_deposit_rate_min');
        $min = $min > 0 ? $min : 30;
        $max = (int)$service->getConfig('gift_deposit_rate_max');
        $max = $max > 0 ? $max : 60;
        if ($max < $min) {
            $max = $min;
        }
        // 0=四舍五入、1=向上取整；未配置时默认 1（不能把 0 当缺省，0 是有效值）
        $roundRaw = $service->getConfig('gift_deposit_round');
        $roundMode = ($roundRaw === false || $roundRaw === null || $roundRaw === '') ? 1 : (int)$roundRaw;
        // 随机百分比（保留 2 位小数，避免整数跳动）
        $rate = rand($min * 100, $max * 100) / 10000; // 0.30 ~ 0.60
        $raw = $finish * $rate;
        if ($roundMode === 1) {
            $deposit = (float)ceil($raw); // 向上取整
        } else {
            $deposit = (float)round($raw, 2); // 四舍五入
        }
        // 兜底：订金不超过订单实付总额，且不低于 0.01（避免 0 订金使分期失效）
        if ($deposit > $finish) {
            $deposit = $finish;
        }
        if ($deposit <= 0) {
            $deposit = $finish; // 极小金额订单直接一次性付清，避免空订金
        }
        $balance = (float)sub($finish, $deposit, 2);
        // 精度归一：尾款为负时回补到订金，确保 deposit+balance == finish
        if ($balance < 0) {
            $balance = 0.0;
            $deposit = $finish;
        }
        return ['deposit' => $deposit, 'balance' => $balance];
    }
}
