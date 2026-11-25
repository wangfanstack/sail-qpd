<?php

namespace app\common\model\exam;

use app\common\model\BaseModel;

/**
 * exam_point_log 合规考试积分赠送台账
 *
 * 幂等口径：uid 唯一（同一用户只发一次），补考/重复通过均不再发放。
 * 状态：1=发放成功、2=发放失败（可补偿重发）、3=已撤销（预留）。
 *
 * @property integer $id (主键)
 * @property integer $uid 获赠用户ID
 * @property string  $username 冗余用户编号
 * @property integer $record_id 触发发放的考试记录ID（exam_record.id）
 * @property integer $config_id 考试配置ID
 * @property string  $score 发放依据：本次实得分
 * @property string  $total_score 本次试卷满分
 * @property string  $points 实际发放积分数
 * @property integer $coin_id 发放币种ID（固定 2=消费积分）
 * @property string  $type 来源类型（exam=合规考试）
 * @property integer $status 状态【1=发放成功、2=发放失败、3=已撤销】
 * @property string  $err_msg 失败原因
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class ExamPointLog extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'exam_point_log';
    protected $pk = 'id';

    /** 发放成功 */
    const STATUS_SUCCESS = 1;
    /** 发放失败（可补偿重发） */
    const STATUS_FAIL = 2;
    /** 已撤销（预留） */
    const STATUS_REVOKED = 3;

    /** 来源类型：合规考试通过 */
    const TYPE_EXAM = 'exam';
}
