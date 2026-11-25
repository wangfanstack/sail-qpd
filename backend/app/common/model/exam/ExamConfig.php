<?php

namespace app\common\model\exam;

use app\common\model\BaseModel;

/**
 * exam_config 考试配置表
 * @property integer $id (主键)
 * @property integer $total_questions 每次考试抽题数量
 * @property integer $pass_score 合格分数线（百分制）
 * @property integer $choice_count 选择题数量
 * @property integer $judge_count 判断题数量
 * @property float    $choice_score 选择题单题分值
 * @property float    $judge_score 判断题单题分值
 * @property integer $exam_duration 考试时限（秒）
 * @property integer $status 状态【0=禁用、1=启用】
 * @property integer $create_time
 * @property integer $update_time
 */
class ExamConfig extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'exam_config';
    protected $pk = 'id';
}
