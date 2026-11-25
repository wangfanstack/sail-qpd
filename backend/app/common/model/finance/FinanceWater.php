<?php

namespace app\common\model\finance;

use app\common\model\BaseModel;

class FinanceWater extends BaseModel
{
    /**
     * 流水表为分表结构（finance_water_<币种>），不存在不带后缀的主表。
     * 注意：think-orm v4 中若定义 $table，initDb 会优先使用 $table 并忽略 suffix，
     * 导致 new 模型时直接探测不存在的 finance_water 主表而报 1146。
     * 因此不能定义 $table，改用类名推导的基础名(finance_water) + $suffix 组合表名。
     * 默认后缀指向必然存在的分表 cash，避免实例化时探测失败；
     * 业务查询通过 setSuffix() 切换到对应币种分表。
     */
    protected $suffix = '_cash';

    /**
     * 流水表为不可变记录，无 update_time 字段，且 create_time 由业务以毫秒时间戳显式写入。
     * 关闭自动时间戳，避免父类 TimestampModel 尝试写入不存在的 update_time 导致 save() 静默失败。
     */
    protected $autoWriteTimestamp = false;

    /**
     * types 字段为 MySQL JSON 列。think-orm v4 会自动解码为数组，
     * 导致 WaterService 中 json_decode($t_info['types']) 传入数组而 TypeError。
     * 声明为 string 关闭自动解码，兼容既有 json_decode 逻辑。
     */
    protected $type = [
        'types' => 'string',
    ];

}