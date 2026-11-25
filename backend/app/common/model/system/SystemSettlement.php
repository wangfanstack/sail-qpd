<?php


namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_settlement 任务管理表
 * @property int $id
 * @property int $type 任务类型(0秒结任务、1定时任务)
 * @property string $code 队列代码
 * @property string $name 任务名称
 * @property int $process_id 定时任务id(定时任务启动时写入)
 * @property string $settle_time 上一次结算时间（间隔类型分/时/天以此为基准计算下次执行时刻）
 * @property int $settle_space 结算间隔数；周类型时为星期几(0=周日、1-6=周一至周六)；月类型时为日期(1-31)
 * @property string $settle_at 定点执行时刻(时:分:秒)，供周/月类型使用；任务执行只改 settle_time，本字段不漂移
 * @property int $settle_type 间隔类型(0=秒、1=分、2=时、3=天、4=月、5=周)
 * @property int $status 状态(0未启用、1已启用)
 * @property string $about 备注
 */
class SystemSettlement extends BaseModel
{
    public $sort = [
        'id' => 'asc',
    ];

    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }
}