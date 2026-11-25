<?php

namespace app\admin\controller\exam;

use app\admin\controller\BaseController;
use app\admin\service\exam\ExamAdminService;
use DI\Attribute\Inject;

class ExamController extends BaseController
{
    #[Inject]
    protected ExamAdminService $service;

    /**
     * 题目列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        $config = $this->service->getListConfig();
        $this->assign($config);
        return $this->fetch();
    }

    /**
     * 新增题目
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                ['question_type', 1],
                'title',
                ['options', []],
                'answer',
                ['sort', 0],
                ['status', 1],
            ]);
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }

    /**
     * 编辑题目
     */
    public function edit()
    {
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        return $this->fetch();
    }

    /**
     * 保存题目
     */
    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id',
            ['question_type', 1],
            'title',
            ['options', []],
            'answer',
            ['sort', 0],
            ['status', 1],
        ]);
        $result = $this->service->save($data);
        $this->result($result);
    }

    /**
     * 修改题目字段（状态等）
     */
    public function modify()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id',
            'field',
            'value',
        ]);
        $result = $this->service->modify($data);
        $this->result($result);
    }

    /**
     * 删除题目
     */
    public function delete()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id',
        ]);
        $result = $this->service->delete((int)$data['id']);
        $this->result($result);
    }

    /**
     * 考试配置
     */
    public function config()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                ['total_questions', 20],
                ['pass_score', 60],
                ['choice_count', 15],
                ['judge_count', 5],
                ['choice_score', 4],
                ['judge_score', 4],
                ['exam_duration', 1800],
            ]);
            $result = $this->service->saveConfig($data);
            $this->result($result);
        }
        $config = $this->service->getConfigInfo();
        $this->assign($config);
        return $this->fetch();
    }

    /**
     * 考试记录列表
     */
    public function records()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getRecordList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }
}
