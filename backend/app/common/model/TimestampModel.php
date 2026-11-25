<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/5
 * Time: 16:10
 */

namespace app\common\model;

use app\common\utils\DateTime;
use think\Model;
use think\model\concern\SoftDelete;

class TimestampModel extends Model
{
    protected $autoWriteTimestamp = DateTime::class; // 开启自动写入（truthy 开关）

    protected $createTime = 'create_time';
    protected $updateTime = 'update_time';

    /**
     * 软删除
     */
    use SoftDelete;

    protected $deleteTime = 'del_time';
    protected $defaultSoftDelete = null; // 默认初始值

    /**
     * 统一时间写入为毫秒级时间戳。
     *
     * 框架原生 getDateTime() 在字段类型为 int/bigint 时会直接返回 time()（秒级），
     * 与本项目全库 create_time/update_time 为 bigint(13) 毫秒时间戳的设计冲突。
     * 这里覆盖为始终返回 msectime()（13 位毫秒），确保自动写入的 create_time /
     * update_time / del_time 均为毫秒级，与业务 msectime() 写入保持一致。
     *
     * 注意：当调用 isAutoWriteTimestamp(false) 关闭自动写入时，
     * 本方法不会被触发，显式传入的时间值可原样落库。
     *
     * @param string $field 字段名
     * @return int 毫秒时间戳
     */
    protected function getDateTime(string $field): int
    {
        return msectime();
    }

    /**
     * 读取时把毫秒/秒级时间戳格式化为日期字符串。
     *
     * 框架原生对时间字段的自动格式化（getWithAttr 中 isTimeAttr && getDateFormat()!==false）
     * 使用 \DateTime::setTimestamp()，该方法只接受秒级，对 13 位毫秒会溢出报错；
     * 因此这里不启用 $dateFormat，而是用通用获取器兼容 10 位(秒)与 13 位(毫秒)时间戳，
     * 保证后台列表等接口返回可读日期，避免直接显示时间戳数字。
     */
    protected function formatTimestampAttr($value): string
    {
        if (empty($value)) {
            return '';
        }
        $ts = (int) $value;
        // 兼容 10 位秒级与 13 位毫秒级
        if ($ts > 0 && $ts < 1e12) {
            $ts *= 1000;
        }
        return date('Y-m-d H:i:s', (int) ($ts / 1000));
    }

    public function getCreateTimeAttr($value)
    {
        return $this->formatTimestampAttr($value);
    }

    public function getUpdateTimeAttr($value)
    {
        return $this->formatTimestampAttr($value);
    }

    public function getDeleteTimeAttr($value)
    {
        return $this->formatTimestampAttr($value);
    }
}