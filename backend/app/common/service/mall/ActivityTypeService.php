<?php

namespace app\common\service\mall;

use app\common\model\mall\MallActivity;
use app\common\model\system\SystemWaterType;

/**
 * 商城活动 - 活动类型配置服务
 *
 * 数据来源：后台「数组参数」system_config_array（field = activity_type），值格式为
 *          {"类型值":"显示名称|流水类型code|触发链路key"}，第三段可省略（默认 order_settle 订单结算发分）。
 *
 * 设计目标：
 *  - 新增「与已实现触发链路相同、仅文案/流水类型不同」的活动类型时，只需后台配置，无需改代码；
 *  - 触发链路（trigger）属代码注册项：未实现的链路必须先在 TRIGGERS 中登记实现后，参数中才能引用。
 *
 * 容错：参数缺失/格式非法时回退 DEFAULT_TYPES（当前唯一链路），保证发分链路绝不因配置问题中断。
 * 缓存：进程内短缓存 60 秒（后台调整配置后最多 1 分钟生效），避免结算链路高频查库。
 */
class ActivityTypeService
{
    /** 触发链路：订单结算发分（支付结算时按订单内礼包商品发分） */
    public const TRIGGER_ORDER_SETTLE = 'order_settle';

    /**
     * 触发链路：学习结算发分（learn_settle）
     * 分销员完成培训（全部启用开班课学完，user_distributor.status 2→3）时触发：
     * 按其已购礼包在本活动中的配置（取积分数额最高一档）发放；全局每位用户只发一次。
     */
    public const TRIGGER_LEARN_SETTLE = 'learn_settle';

    /** 已实现的触发链路注册表（key => 说明）；后台参数中只能引用此处登记的 key */
    public const TRIGGERS = [
        self::TRIGGER_ORDER_SETTLE => '订单结算发分',
        self::TRIGGER_LEARN_SETTLE => '学习结算发分',
    ];

    /** 数组参数名（system_config_array.field） */
    public const PARAM_FIELD = 'activity_type';

    /** 默认流水类型 code（参数缺失/非法时兜底） */
    public const DEFAULT_WATER_CODE = 'mallActivityPoint';

    /**
     * 学习课程送积分默认流水类型 code（参数缺失/非法时兜底）
     * 需与后台数组参数 activity_type 中 type=3 的配置保持一致（当前为 learnActivityPoint）
     */
    public const LEARN_WATER_CODE = 'learnActivityPoint';

    /** 默认类型配置（与 MallActivity 常量保持一致，仅作兜底） */
    public const DEFAULT_TYPES = [
        MallActivity::TYPE_BUY_GIFT_POINT => [
            'name'       => '买礼包送积分',
            'water_code' => self::DEFAULT_WATER_CODE,
            'trigger'    => self::TRIGGER_ORDER_SETTLE,
        ],
        MallActivity::TYPE_LEARN_POINT => [
            'name'       => '学习课程送积分',
            'water_code' => self::LEARN_WATER_CODE,
            'trigger'    => self::TRIGGER_LEARN_SETTLE,
        ],
    ];

    /** 进程内短缓存有效期（秒）：后台调整配置后最多延迟 1 分钟生效 */
    private const CACHE_TTL = 60;

    /** @var array|null ['time' => int, 'types' => array] */
    private static ?array $cache = null;

    /**
     * 全部活动类型配置
     * @return array<int, array{name: string, water_code: string, trigger: string}>
     */
    public static function types(): array
    {
        $now = time();
        if (self::$cache !== null && ($now - self::$cache['time']) < self::CACHE_TTL) {
            return self::$cache['types'];
        }
        $types = self::load();
        self::$cache = ['time' => $now, 'types' => $types];
        return $types;
    }

    /**
     * 指定触发链路下的活动类型 ID 集合（供发放筛选；可能为空表示无此类活动类型）
     * @param string|null $trigger 为空表示不过滤链路
     * @return int[]
     */
    public static function typeIds(string $trigger = null): array
    {
        $ids = [];
        foreach (self::types() as $type => $item) {
            if ($trigger === null || $item['trigger'] === $trigger) {
                $ids[] = (int)$type;
            }
        }
        return $ids;
    }

    /**
     * 类型显示名（未配置时返回"未知(类型值)"，便于排查）
     */
    public static function name(int $type): string
    {
        $types = self::types();
        if (isset($types[$type]['name'])) {
            return $types[$type]['name'];
        }
        return '未知(' . $type . ')';
    }

    /**
     * 活动类型对应的流水类型 code（未配置时回退默认 code）
     */
    public static function waterCode(int $type): string
    {
        $types = self::types();
        return $types[$type]['water_code'] ?? self::DEFAULT_WATER_CODE;
    }

    /**
     * 活动类型对应的触发链路（未配置时回退默认链路）
     */
    public static function trigger(int $type): string
    {
        $types = self::types();
        return $types[$type]['trigger'] ?? self::TRIGGER_ORDER_SETTLE;
    }

    /**
     * 是否为当前已配置（合法）的活动类型
     */
    public static function isValid(int $type): bool
    {
        return isset(self::types()[$type]);
    }

    /**
     * 类型下拉选项（供后台表单渲染）
     * @return array<int, array{value: int, label: string}>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::types() as $type => $item) {
            $options[] = ['value' => (int)$type, 'label' => $item['name']];
        }
        return $options;
    }

    /**
     * 清空进程内缓存（后台保存/删除该参数后可调用；其他常驻进程随 TTL 自然到期）
     */
    public static function flushCache(): void
    {
        self::$cache = null;
    }

    /**
     * 校验后台提交的活动类型参数值（供数组参数保存时调用）
     * 规则：键为正整数；值为 "显示名称|流水类型code[|触发链路]"；流水 code 必须已在 system_water_type 登记
     * @param mixed $value 已 json_encode 的字符串或数组
     * @return string|null 错误信息，null 表示通过
     */
    public static function validateRawValue($value): ?string
    {
        $arr = is_string($value) ? json_decode($value, true) : (array)$value;
        if (!is_array($arr) || empty($arr)) {
            return '活动类型配置不能为空';
        }

        $codes = [];
        foreach ($arr as $type => $item) {
            if ((int)$type <= 0) {
                return '活动类型键必须为大于 0 的整数（当前：' . $type . '）';
            }
            // 原始参数值为 "名称|流水类型code[|触发链路]" 字符串（此处未经 ConfigArrayService 拆分），
            // 需自行按 "|" 拆分；同时兼容已是数组的入参
            $item = is_array($item) ? $item : explode('|', (string)$item);
            $name = trim((string)($item[0] ?? ''));
            $waterCode = trim((string)($item[1] ?? ''));
            $trigger = trim((string)($item[2] ?? self::TRIGGER_ORDER_SETTLE));
            if ($name === '') {
                return '活动类型[' . $type . ']缺少显示名称，格式应为：名称|流水类型code|触发链路';
            }
            if ($waterCode === '') {
                return '活动类型[' . $type . ']缺少流水类型code，格式应为：名称|流水类型code|触发链路';
            }
            if (!isset(self::TRIGGERS[$trigger])) {
                return '活动类型[' . $type . ']的触发链路[' . $trigger . ']尚未实现，可用值：'
                    . implode('、', array_keys(self::TRIGGERS));
            }
            $codes[$waterCode] = $type;
        }

        // 流水类型 code 必须在 system_water_type 中已登记（否则用户端流水筛选与展示不完整）
        if (!empty($codes)) {
            $exist = (new SystemWaterType())
                ->whereIn('code', array_keys($codes))
                ->whereNull('del_time')
                ->column('code');
            $missing = array_diff(array_keys($codes), (array)$exist);
            if (!empty($missing)) {
                return '流水类型[' . implode('、', $missing)
                    . ']未在「流水类型」中登记，请先到 系统设置-流水类型 新增对应 code';
            }
        }

        return null;
    }

    /**
     * 读取并解析参数（内部方法，带兜底）
     * @return array<int, array{name: string, water_code: string, trigger: string}>
     */
    private static function load(): array
    {
        try {
            // isArr(true)：值格式为"名称|流水code|触发链路"时返回完整数组（沿用项目既有约定）
            $raw = arrConfig()->isArr(true)->getParam(self::PARAM_FIELD);
        } catch (\Throwable $e) {
            // 参数未配置或读取异常：回退默认配置，保证发分链路不中断
            return self::DEFAULT_TYPES;
        }
        if (!is_array($raw) || empty($raw)) {
            return self::DEFAULT_TYPES;
        }

        $types = [];
        foreach ($raw as $type => $item) {
            $type = (int)$type;
            $item = (array)$item;
            $name      = trim((string)($item[0] ?? ''));
            $waterCode = trim((string)($item[1] ?? ''));
            $trigger   = trim((string)($item[2] ?? self::TRIGGER_ORDER_SETTLE));
            if ($type <= 0 || $name === '') {
                continue;
            }
            $types[$type] = [
                'name'       => $name,
                'water_code' => $waterCode !== '' ? $waterCode : self::DEFAULT_WATER_CODE,
                // 未登记的链路统一回落默认链路，避免非法配置导致类型无法发放
                'trigger'    => isset(self::TRIGGERS[$trigger]) ? $trigger : self::TRIGGER_ORDER_SETTLE,
            ];
        }

        return $types ?: self::DEFAULT_TYPES;
    }
}
