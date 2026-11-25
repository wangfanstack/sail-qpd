<?php

namespace app\common\model\exam;

use app\common\model\BaseModel;

/**
 * exam_record 考试记录表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $config_id 考试配置ID
 * @property integer $total_questions 总题数
 * @property integer $correct_count 答对题数
 * @property string  $score 得分（百分制）
 * @property float   $obtained_score 实得分（按分值计算）
 * @property float   $total_score 本次考试满分
 * @property integer $choice_correct 答对选择题数
 * @property integer $judge_correct 答对判断题数
 * @property integer $is_pass 是否通过【0=未通过、1=通过】
 * @property mixed   $detail 答题明细【json格式】
 * @property integer $status 状态【0=无效、1=有效】
 * @property integer $create_time
 * @property integer $update_time
 */
class ExamRecord extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'exam_record';
    protected $pk = 'id';

    public function getDetailAttr($value)
    {
        if (empty($value)) return [];
        return json_decode($value, true);
    }

    public function setDetailAttr($value)
    {
        return json_encode($value);
    }
}
