<?php

namespace app\api\service\exam;

use app\common\model\exam\ExamConfig;
use app\common\model\exam\ExamQuestion;
use app\common\model\exam\ExamRecord;
use app\common\service\CHttpResponse;
use app\common\service\exam\ExamPointService;
use support\Log;

class ExamService
{
    private $questionModel;
    private $configModel;
    private $recordModel;

    public function __construct()
    {
        $this->questionModel = new ExamQuestion();
        $this->configModel = new ExamConfig();
        $this->recordModel = new ExamRecord();
    }

    /**
     * 将 options 统一为 {"A":"内容"} 关联数组格式（兼容旧 [{key,value}] 与字符串）
     */
    private function formatOptions($options): array
    {
        if (empty($options)) {
            return [];
        }
        if (is_string($options)) {
            $options = json_decode($options, true) ?: [];
        }
        // 旧格式 [{key:"A", value:"内容"}] -> {"A":"内容"}
        if (isset($options[0]) && is_array($options[0]) && isset($options[0]['key'])) {
            $result = [];
            foreach ($options as $item) {
                $result[$item['key']] = $item['value'] ?? '';
            }
            return $result;
        }
        return $options;
    }

    /**
     * 获取考试配置
     * @return CHttpResponse
     */
    public function getConfig(): CHttpResponse
    {
        $config = $this->configModel->where('status', 1)->find();
        if (empty($config)) {
            return res()->fail('考试配置不存在');
        }
        $config = $config->toArray();
        $config['total_score'] = round(
            $config['choice_count'] * $config['choice_score'] + $config['judge_count'] * $config['judge_score'],
            2
        );
        $config['pass_line'] = round($config['total_score'] * $config['pass_score'] / 100, 2);
        return res()->success($config, '获取成功');
    }

    /**
     * 获取考试题目（随机抽题）
     * @return CHttpResponse
     */
    public function getQuestions(): CHttpResponse
    {
        $config = $this->configModel->where('status', 1)->find();
        if (empty($config)) {
            return res()->fail('考试配置不存在');
        }

        // 随机抽取选择题
        $choices = $this->questionModel
            ->where('question_type', ExamQuestion::TYPE_CHOICE)
            ->where('status', 1)
            ->whereNull('del_time')
            ->orderRand()
            ->limit($config['choice_count'])
            ->field('id,question_type,title,options,sort')
            ->select()
            ->toArray();

        // 随机抽取判断题
        $judges = $this->questionModel
            ->where('question_type', ExamQuestion::TYPE_JUDGE)
            ->where('status', 1)
            ->whereNull('del_time')
            ->orderRand()
            ->limit($config['judge_count'])
            ->field('id,question_type,title,options,sort')
            ->select()
            ->toArray();

        $questions = array_merge($choices, $judges);
        shuffle($questions);

        // 统一 options 输出格式为 {"A":"内容"} 关联对象，并按题型附加每题分值
        foreach ($questions as &$q) {
            $options = $this->formatOptions($q['options'] ?? []);
            // 判断题选项固定为 A=正确、B=错误，仅保留 A/B，与选择题结构完全一致
            if ($q['question_type'] == ExamQuestion::TYPE_JUDGE) {
                $options = [
                    'A' => $options['A'] ?? '正确',
                    'B' => $options['B'] ?? '错误',
                ];
            }
            $q['options'] = $options;
            $q['score'] = $q['question_type'] == ExamQuestion::TYPE_JUDGE
                ? floatval($config['judge_score'])
                : floatval($config['choice_score']);
        }
        unset($q);

        $totalScore = round(
            $config['choice_count'] * $config['choice_score'] + $config['judge_count'] * $config['judge_score'],
            2
        );

        return res()->success([
            'questions' => $questions,
            'total' => count($questions),
            'duration' => $config['exam_duration'],
            'pass_score' => $config['pass_score'],
            'choice_score' => floatval($config['choice_score']),
            'judge_score' => floatval($config['judge_score']),
            'total_score' => $totalScore,
            'pass_line' => round($totalScore * $config['pass_score'] / 100, 2),
        ], '获取成功');
    }

    /**
     * 提交考试答案
     * @param int $uid 用户ID
     * @param array $answers 答案 [['question_id' => 1, 'answer' => 'A'], ...]
     * @return CHttpResponse
     */
    public function submitExam(int $uid, array $answers): CHttpResponse
    {
        if (empty($answers)) {
            return res()->fail('答题数据不能为空');
        }

        $config = $this->configModel->where('status', 1)->find();
        if (empty($config)) {
            return res()->fail('考试配置不存在');
        }

        // 评分基准：分母固定为「试卷题数 / 试卷满分」，不随提交题数变化。
        // 旧实现以 count(命中题目) 作分母，只提交 1 题、或对同一题重复提交，
        // 即可把得分抬到 100%/2000%（判定通过）；叠加「通过送积分」后即为刷积分漏洞，
        // 故此处口径必须固定。
        $choiceCount = (int)$config['choice_count'];
        $judgeCount  = (int)$config['judge_count'];
        $choiceScore = (float)$config['choice_score'];
        $judgeScore  = (float)$config['judge_score'];
        $paperQuestions = $choiceCount + $judgeCount;
        $paperScore = round($choiceCount * $choiceScore + $judgeCount * $judgeScore, 2);
        if ($paperQuestions <= 0 || $paperScore <= 0) {
            Log::error('考试配置题数或分值为 0，无法评分', ['config_id' => $config['id']]);
            return res()->fail('考试配置异常，请联系管理员');
        }

        // 答案去重：同一 question_id 只计一次（保留首次提交），杜绝「一题多答」重复计分
        $normalized = $this->normalizeAnswers($answers);
        if (empty($normalized)) {
            return res()->fail('答题数据不能为空');
        }
        if (count($normalized) > $paperQuestions) {
            return res()->fail('提交的题数超出试卷题数');
        }

        // 获取所有题目的正确答案
        $questions = $this->questionModel
            ->whereIn('id', array_keys($normalized))
            ->where('status', 1)
            ->whereNull('del_time')
            ->column('id,question_type,title,options,answer', 'id');

        if (empty($questions)) {
            return res()->fail('未找到有效的考试题目');
        }

        // 批改答案（纯计算，抽为独立方法便于验证）
        $graded = $this->gradeAnswers($normalized, $questions, $choiceScore, $judgeScore);
        $correctCount = $graded['correct_count'];
        $choiceCorrect = $graded['choice_correct'];
        $judgeCorrect = $graded['judge_correct'];
        $obtainedScore = $graded['obtained_score'];
        $detail = $graded['detail'];

        // 分母固定为试卷满分（防刷）；但若考试期间有题被禁用/删除，这些题必然失分，
        // 用户可能永远达不到及格线。此处留痕，便于定位"总是考不过"类客诉。
        $answeredValid = count(array_intersect_key($normalized, $questions));
        if ($answeredValid < $paperQuestions) {
            Log::warning('考试提交：有效题数少于试卷题数', [
                'uid' => $uid,
                'submitted' => count($normalized),
                'valid' => $answeredValid,
                'paper' => $paperQuestions,
            ]);
        }

        // 百分制得分 = 实得分 / 试卷满分 × 100（分母固定，少提交不会抬高得分）
        $score = round($obtainedScore / $paperScore * 100, 2);
        $isPass = $score >= (float)$config['pass_score'] ? 1 : 0;
        $now = msectime();

        // 保存考试记录
        try {
            $recordId = $this->recordModel->insertGetId([
                'uid' => $uid,
                'config_id' => $config['id'],
                'total_questions' => $paperQuestions,
                'correct_count' => $correctCount,
                'score' => $score,
                'obtained_score' => $obtainedScore,
                'total_score' => $paperScore,
                'choice_correct' => $choiceCorrect,
                'judge_correct' => $judgeCorrect,
                'is_pass' => $isPass,
                'detail' => json_encode($detail),
                'status' => 1,
                'create_time' => $now,
                'update_time' => $now,
            ]);
        } catch (\Exception $e) {
            Log::error('保存考试记录失败: ' . $e->getMessage());
            return res()->fail('保存考试记录失败');
        }

        // 合规考试通过送积分：每人仅一次（uid 唯一）。
        // 服务内仅包裹了事务段，预检查查询（读考试记录/台账/用户）仍在 try 外，
        // 例如 exam_point_log 未建表时会抛异常并穿透到本接口（而考试记录已入库，
        // 用户重试会产生重复考试记录），故此处再做一层兜底，任异常都降级为无积分提示。
        try {
            $pointReward = (new ExamPointService())->grantByRecord($uid, (int)$recordId);
        } catch (\Throwable $e) {
            setErrLog("考试提交：积分发放异常 uid={$uid} record={$recordId}", $e);
            $pointReward = [
                'granted' => false,
                'points' => 0,
                'coin_id' => ExamPointService::COIN_ID,
                'coin_name' => ExamPointService::COIN_NAME,
                'already_granted' => false,
                'message' => '',
            ];
        }

        // 结果文案：通过时附带积分提示
        if ($isPass != 1) {
            $message = '很遗憾，未通过考试';
        } elseif (!empty($pointReward['granted']) || !empty($pointReward['already_granted'])) {
            $message = '恭喜，考试通过！' . $pointReward['message'];
        } else {
            $message = '恭喜，考试通过！';
        }

        return res()->success([
            'record_id' => $recordId,
            'total_questions' => $paperQuestions,
            'correct_count' => $correctCount,
            'score' => $score,
            'obtained_score' => $obtainedScore,
            'total_score' => $paperScore,
            'choice_correct' => $choiceCorrect,
            'judge_correct' => $judgeCorrect,
            'is_pass' => $isPass == 1,
            'pass_score' => $config['pass_score'],
            'detail' => $detail,
            'point_reward' => $pointReward,
        ], $message);
    }

    /**
     * 答案归一化：按 question_id 去重（保留首次提交）+ 答案大写去空格
     *
     * 纯计算、无数据库依赖，供 submitExam 与验证脚本复用。
     *
     * @param array $answers 原始答案 [['question_id' => 1, 'answer' => 'a'], ...]
     * @return array [question_id => 'A']，非法 question_id 会被丢弃
     */
    protected function normalizeAnswers(array $answers): array
    {
        $normalized = [];
        foreach ($answers as $ans) {
            $qid = (int)($ans['question_id'] ?? 0);
            if ($qid <= 0) {
                continue;
            }
            // 同一题重复提交以「最后一次」为准：前端改答案后整包重发时，
            // 保留首次会把用户后来改对的答案丢弃，导致明明答对却判错。
            // 防重复计分已由「每题只保留一条 + 分母固定为试卷满分」保证。
            $normalized[$qid] = strtoupper(trim((string)($ans['answer'] ?? '')));
        }
        return $normalized;
    }

    /**
     * 批改答案（纯计算，无数据库依赖）：按题型分值加权得到实得分
     *
     * @param array $normalized 已去重的答案 [question_id => 'A']
     * @param array $questions 题库 [id => [question_type, title, answer, ...]]
     * @param float $choiceScore 选择题单题分值
     * @param float $judgeScore 判断题单题分值
     * @return array{correct_count:int, choice_correct:int, judge_correct:int, obtained_score:float, detail:array}
     */
    protected function gradeAnswers(array $normalized, array $questions, float $choiceScore, float $judgeScore): array
    {
        $correctCount = 0;
        $choiceCorrect = 0;
        $judgeCorrect = 0;
        $obtainedScore = 0.0;
        $detail = [];

        foreach ($normalized as $qid => $userAnswer) {
            if (!isset($questions[$qid])) {
                continue;
            }
            $question = $questions[$qid];
            $isJudge = (int)$question['question_type'] === ExamQuestion::TYPE_JUDGE;
            $questionScore = $isJudge ? $judgeScore : $choiceScore;
            $correctAnswer = strtoupper(trim((string)$question['answer']));
            $isRight = ($userAnswer !== '' && $userAnswer === $correctAnswer);

            if ($isRight) {
                $correctCount++;
                // 与项目 decimal 计算范式一致（add/mul/sub），避免非 4.00 分值累加产生浮点尾差
                $obtainedScore = add($obtainedScore, $questionScore, 2);
                if ($isJudge) {
                    $judgeCorrect++;
                } else {
                    $choiceCorrect++;
                }
            }

            $detail[$qid] = [
                'question_title' => $question['title'],
                'question_type' => $question['question_type'],
                'user_answer' => $userAnswer,
                'correct_answer' => $correctAnswer,
                'is_right' => $isRight,
                'question_score' => $questionScore,
            ];
        }

        return [
            'correct_count' => $correctCount,
            'choice_correct' => $choiceCorrect,
            'judge_correct' => $judgeCorrect,
            'obtained_score' => round($obtainedScore, 2),
            'detail' => $detail,
        ];
    }

    /**
     * 查询用户考试通过状态
     * @param int $uid 用户ID
     * @return CHttpResponse
     */
    public function getPassStatus(int $uid): CHttpResponse
    {
        // 查询用户最新的考试记录
        $lastRecord = $this->recordModel
            ->where('uid', $uid)
            ->where('status', 1)
            ->order('create_time', 'desc')
            ->find();

        // 查询历史最高分记录
        $bestRecord = $this->recordModel
            ->where('uid', $uid)
            ->where('status', 1)
            ->order('score', 'desc')
            ->find();

        $result = [
            'is_pass' => false,
            'pass_time' => 0,
            'best_score' => 0,
            'last_score' => 0,
            'last_exam_time' => 0,
            'total_exam_count' => 0,
        ];

        if ($bestRecord) {
            $result['best_score'] = floatval($bestRecord['score']);
            $result['best_obtained_score'] = floatval($bestRecord['obtained_score'] ?? 0);
            $result['best_total_score'] = floatval($bestRecord['total_score'] ?? 0);
        }

        if ($lastRecord) {
            $result['is_pass'] = $lastRecord['is_pass'] == 1;
            $result['pass_time'] = $result['is_pass'] ? $lastRecord['create_time'] : 0;
            $result['last_score'] = floatval($lastRecord['score']);
            $result['last_obtained_score'] = floatval($lastRecord['obtained_score'] ?? 0);
            $result['last_total_score'] = floatval($lastRecord['total_score'] ?? 0);
            $result['last_exam_time'] = $lastRecord['create_time'];
        }

        // 历史通过记录
        $passRecord = $this->recordModel
            ->where('uid', $uid)
            ->where('is_pass', 1)
            ->where('status', 1)
            ->order('create_time', 'desc')
            ->find();

        if ($passRecord) {
            $result['is_pass'] = true;
            $result['pass_time'] = $passRecord['create_time'];
        }

        $result['total_exam_count'] = $this->recordModel
            ->where('uid', $uid)
            ->where('status', 1)
            ->count();

        return res()->success($result, '查询成功');
    }

    /**
     * 获取用户考试记录列表
     * @param int $uid 用户ID
     * @param int $page
     * @param int $limit
     * @return CHttpResponse
     */
    public function getRecordList(int $uid, int $page = 1, int $limit = 10): CHttpResponse
    {
        $records = $this->recordModel
            ->where('uid', $uid)
            ->where('status', 1)
            ->order('create_time', 'desc')
            ->page($page, $limit)
            ->select()
            ->toArray();

        return res()->success($records, '查询成功');
    }
}