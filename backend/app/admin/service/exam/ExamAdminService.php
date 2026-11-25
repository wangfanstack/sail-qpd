<?php

namespace app\admin\service\exam;

use app\common\model\exam\ExamConfig;
use app\common\model\exam\ExamQuestion;
use app\common\model\exam\ExamRecord;
use app\admin\service\BaseService;
use app\common\model\Users;

class ExamAdminService extends BaseService
{
    public function __construct()
    {
        $this->model = new ExamQuestion();
    }

    public function getListConfig(): array
    {
        $typeMap = ExamQuestion::TYPE_MAP;
        return compact('typeMap');
    }

    /**
     * 获取题目列表
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);

        $list = $this->model
            ->where($where)
            ->whereNull('del_time')
            ->order('question_type', 'asc')
            ->order('sort', 'desc')
            ->order('id', 'desc')
            ->paginate($limit);

        // 添加题型名称
        if ($list && method_exists($list, 'items')) {
            foreach ($list->items() as &$item) {
                $item['question_type_name'] = ExamQuestion::TYPE_MAP[(int)$item['question_type']] ?? '未知';
            }
        }

        return res()->success($list);
    }

    /**
     * 获取题目详情
     */
    public function getInfo($id)
    {
        $info = $this->model->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('题目不存在');
        }
        $info = $info->toArray();
        // options 已由模型 getOptionsAttr 归一化为 {"A":"内容"} 关联数组格式
        return res()->success(compact('info'));
    }

    /**
     * 新增题目
     */
    public function add($data)
    {
        try {
            // 判断题固定选项 A=对、B=错（关联数组格式 {"A":"对","B":"错"}）
            if ((int)$data['question_type'] == ExamQuestion::TYPE_JUDGE) {
                $data['options'] = ['A' => '对', 'B' => '错'];
            }

            $data['create_time'] = msectime();
            $data['update_time'] = msectime();

            $id = $this->model->insertAuto($data);
            if (!$id) {
                return res()->fail('添加失败');
            }
            return res()->success(null, '添加成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    /**
     * 保存题目
     */
    public function save($data)
    {
        try {
            $info = $this->model->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('题目不存在');
            }

            // 判断题固定选项 A=对、B=错（关联数组格式 {"A":"对","B":"错"}）
            if ((int)$data['question_type'] == ExamQuestion::TYPE_JUDGE) {
                $data['options'] = ['A' => '对', 'B' => '错'];
            }

            $data['update_time'] = msectime();
            $info->save($data);
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    /**
     * 修改题目字段（如状态启用/禁用）
     * @param array $data ['id'=>int, 'field'=>string, 'value'=>mixed]
     */
    public function modify($data)
    {
        // 仅允许修改白名单字段，避免越权更新
        $allowFields = ['status'];
        if (!in_array($data['field'], $allowFields, true)) {
            return res()->fail('不允许修改该字段');
        }
        $info = $this->model->whereNull('del_time')->find($data['id']);
        if (empty($info)) {
            return res()->fail('题目不存在');
        }
        $info->save([$data['field'] => $data['value']]);
        return res()->success(null, '操作成功');
    }

    /**
     * 删除题目（软删除）
     */
    public function delete($id)
    {
        $info = $this->model->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('题目不存在');
        }
        $info->save(['del_time' => msectime()]);
        return res()->success(null, '删除成功');
    }

    /**
     * 保存考试配置
     */
    public function saveConfig($data)
    {
        // 单题分值须为大于 0 的数值
        $choiceScore = floatval($data['choice_score'] ?? 0);
        $judgeScore = floatval($data['judge_score'] ?? 0);
        if ($choiceScore <= 0 || $judgeScore <= 0) {
            return res()->fail('单题分值必须大于 0');
        }
        // 题数一致性：选择题数 + 判断题数 必须等于总题数
        $choiceCount = intval($data['choice_count'] ?? 0);
        $judgeCount = intval($data['judge_count'] ?? 0);
        $totalQuestions = intval($data['total_questions'] ?? 0);
        if (($choiceCount + $judgeCount) != $totalQuestions) {
            return res()->fail('选择题数量与判断题数量之和必须等于总题数');
        }

        $configModel = new ExamConfig();
        $config = $configModel->find(1);

        $data['update_time'] = msectime();
        if ($config) {
            $config->save($data);
        } else {
            $data['create_time'] = msectime();
            $configModel->insert($data);
        }
        return res()->success(null, '保存成功');
    }

    /**
     * 获取考试配置
     */
    public function getConfigInfo()
    {
        $configModel = new ExamConfig();
        $config = $configModel->find(1);

        return ['config' => $config ?: []];
    }

    /**
     * 获取考试记录列表
     */
    public function getRecordList($data)
    {
        $recordModel = new ExamRecord();
        $userModel = new Users();

        list($page, $limit, $where) = $this->model->buildTableParames($data);

        $list = $recordModel
            ->alias('er')
            ->join(['users' => 'u'], 'u.id = er.uid', 'left')
            ->field('er.*,u.username')
            ->where($where)
            ->order('er.create_time', 'desc')
            ->paginate($limit);

        return res()->success($list);
    }
}
