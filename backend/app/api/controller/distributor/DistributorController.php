<?php

namespace app\api\controller\distributor;

use app\api\controller\BaseController;
use app\api\service\distributor\DistributorService;
use DI\Attribute\Inject;

class DistributorController extends BaseController
{
    #[Inject]
    protected DistributorService $service;

    /**
     * 获取分销员入驻状态与进度
     */
    public function status()
    {
        $result = $this->service->getStatus((int)$this->userId);
        $this->result($result);
    }

    /**
     * 签署分销承诺书（**旧接口，过渡期**）
     *
     * 依据 v3.2 §13.6：过渡期保留路由但**不再执行任何写入**，一律返回引导错误；
     * 正式签署改由 `POST /api/distributor/sign/create` 走 e签宝电子签署。
     * 一个版本周期后移除本接口。
     *
     * ⚠️ 前端必须同步发版，否则老版本用户签署会被阻断（建议灰度放量并观察老版本占比）。
     */
    public function sign()
    {
        $this->result(res()->fail('请升级至最新版本，通过电子签署完成协议签署'));
    }

    /**
     * 完成分销培训学习
     */
    public function training()
    {
        $result = $this->service->completeTraining((int)$this->userId);
        $this->result($result);
    }

    /**
     * 提交分销资格考试
     */
    public function examSubmit()
    {
        list($answers) = $this->request->postMore([
            ['answers', []],
        ], true);

        $result = $this->service->submitExam((int)$this->userId, $answers);
        $this->result($result);
    }

    /**
     * 获取分销资格考试配置
     */
    public function examConfig()
    {
        $result = $this->service->getExamConfig();
        $this->result($result);
    }

    /**
     * 获取分销资格考试题目
     */
    public function examQuestions()
    {
        $result = $this->service->getExamQuestions();
        $this->result($result);
    }

    /**
     * 获取用户分销考试结果
     */
    public function examResult()
    {
        $result = $this->service->getExamResult((int)$this->userId);
        $this->result($result);
    }

    /**
     * 注册成为分销员（考试通过后可显式调用）
     */
    public function register()
    {
        $result = $this->service->register((int)$this->userId);
        $this->result($result);
    }

    /**
     * 一键成为正式分销员（仅限解锁分销员白名单用户）
     * 白名单用户通过后台跳过配置到达待注册状态后，无需签署/学习/考试即可直接注册
     */
    public function quickRegister()
    {
        $result = $this->service->quickRegister((int)$this->userId);
        $this->result($result);
    }
}
