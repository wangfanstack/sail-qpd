<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/27
 * Time: 15:00
 */

namespace app\common\utils;

use Stringable;
use think\model\contract\Modelable;
use think\model\contract\Typeable;

/**
 * 毫秒级时间戳工具类。
 * 实现 think\model\contract\Typeable，使其可作为模型字段类型转换器（读取/写入）。
 */
class DateTime implements Typeable, Stringable
{
    public $time;

    public function __construct($value = null)
    {
        if ($value) {
            $this->time = formatTime($value);
        } else {
            $this->time = msectime();
        }
    }

    /**
     * Typeable 接口：从存储值构造对象。
     * @param mixed      $value 数据库存储的毫秒时间戳（int/string）
     * @param Modelable  $model
     */
    public static function from(mixed $value, Modelable $model)
    {
        $static = new static();
        // 自动写入时 $value 为 'now'，使用当前毫秒时间；读取时 $value 为毫秒时间戳
        $static->time = ($value && $value !== 'now') ? formatTime($value) : msectime();
        return $static;
    }

    public function value()
    {
        return $this->time;
    }

    /**
     * 读取原始毫秒时间戳（绕过模型的读取格式化获取器）。
     *
     * 背景：TimestampModel 为 create_time / update_time / del_time 定义了读取获取器
     * （getCreateTimeAttr 等，见 app/common/model/TimestampModel.php），
     * 模型读取（含 toArray()）时会把这些字段格式化为 'Y-m-d H:i:s' 字符串；
     * 此时直接 (int) 强转只会保留年份（"2026-09-18 10:00:00" → 2026）。
     * 接口层需要返回毫秒时间戳（接口文档约定所有 *_time 为毫秒 bigint）时，
     * 必须用本方法取未经获取器转换的原始值，例如：
     *   'create_time' => DateTime::rawTimestamp($row, 'create_time'),
     *
     * @param mixed  $row   模型实例 / 数组 / 标量（标量按原值归一化）
     * @param string $field 字段名（$row 为标量时可省略）
     * @return int 毫秒时间戳；取不到或非法时返回 0
     */
    public static function rawTimestamp($row, string $field = ''): int
    {
        if (is_object($row) && method_exists($row, 'getData')) {
            // think-orm：getData($name) 返回未经获取器/类型转换的原始字段值
            $value = $row->getData($field);
        } elseif (is_array($row)) {
            $value = $row[$field] ?? null;
        } elseif (is_scalar($row)) {
            $value = $row;
        } else {
            return 0;
        }

        if ($value === null || $value === '') {
            return 0;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }
        // 兼容传入值已被格式化为日期字符串的场景（如来自 toArray() 的数组）
        $ts = strtotime((string) $value);
        return $ts > 0 ? $ts * 1000 : 0;
    }

    public function __toString(): string
    {
        return (string) $this->time;
    }
}
