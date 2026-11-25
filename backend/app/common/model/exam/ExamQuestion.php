<?php

namespace app\common\model\exam;

use app\common\model\BaseModel;

/**
 * exam_question 考试题库表
 * @property integer $id (主键)
 * @property integer $question_type 题目类型【1=选择题、2=判断题】
 * @property string  $title 题目标题
 * @property mixed   $options 选项列表【json格式】
 * @property string  $answer 正确答案
 * @property integer $sort 排序
 * @property integer $status 状态【0=禁用、1=启用】
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class ExamQuestion extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'exam_question';
    protected $pk = 'id';

    const TYPE_CHOICE = 1; // 选择题
    const TYPE_JUDGE  = 2; // 判断题

    const TYPE_MAP = [
        self::TYPE_CHOICE => '选择题',
        self::TYPE_JUDGE  => '判断题',
    ];

    public function getOptionsAttr($value)
    {
        $decoded = json_decode((string)$value, true);
        if (!is_array($decoded)) {
            return [];
        }
        // 已是关联数组 {"A":"内容"} 直接返回
        if (!isset($decoded[0])) {
            return $decoded;
        }
        // 兼容旧格式 [{key:"A", value:"内容"}]，统一转换为关联数组 {"A":"内容"}
        if (is_array($decoded[0]) && isset($decoded[0]['key'])) {
            $result = [];
            foreach ($decoded as $item) {
                $result[$item['key']] = $item['value'] ?? '';
            }
            return $result;
        }
        return $decoded;
    }

    public function setOptionsAttr($value)
    {
        return json_encode($value);
    }
}
