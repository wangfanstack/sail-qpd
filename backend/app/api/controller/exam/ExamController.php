<?php

namespace app\api\controller\exam;

use app\api\controller\BaseController;
use app\api\service\exam\ExamService;
use DI\Attribute\Inject;

class ExamController extends BaseController
{
    #[Inject]
    protected ExamService $service;

    /**
     * 获取考试配置
     */
    public function config()
    {
        $result = $this->service->getConfig();
        $this->result($result);
    }

    /**
     * 获取考试题目（随机抽题）
     */
    public function questions()
    {
        $result = $this->service->getQuestions();
        $this->result($result);
    }

    /**
     * 提交考试答案
     */
    public function submit()
    {
        $uid = $this->userId;
        list($answers) = $this->request->postMore([
            ['answers', []],
        ], true);

        $result = $this->service->submitExam($uid, $answers);
        $this->result($result);
    }

    /**
     * 查询考试通过状态
     */
    public function passStatus()
    {
        $uid = $this->userId;
        $result = $this->service->getPassStatus($uid);
        $this->result($result);
    }

    /**
     * 获取考试记录列表
     */
    public function recordList()
    {
        $uid = $this->userId;
        list($page, $limit) = $this->request->getMore([
            ['page', 1],
            ['limit', 10],
        ], true);

        $result = $this->service->getRecordList($uid, (int)$page, (int)$limit);
        $this->result($result);
    }
}
