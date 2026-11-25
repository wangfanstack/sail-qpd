<?php

namespace app\admin\controller\distributor;

use app\admin\controller\BaseController;
use app\admin\service\distributor\DistributorUnlockWhitelistService;
use DI\Attribute\Inject;

/**
 * 解锁分销员白名单后台控制器
 * 允许管理员指定用户跳过入驻流程中的部分/全部强制步骤（签署承诺书、培训学习、资格考试），一键成为正式分销员
 */
class DistributorUnlockWhitelistController extends BaseController
{
    #[Inject]
    protected DistributorUnlockWhitelistService $service;

    /**
     * 白名单列表 / 页面
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $page = max(1, (int)($get['page'] ?? 1));
            $limit = min(100, max(1, (int)($get['limit'] ?? 10)));
            $keyword = trim($get['keyword'] ?? '');

            $result = $this->service->getList([
                'page' => $page,
                'limit' => $limit,
                'keyword' => $keyword,
                // 前端 common.table.render 搜索提交的参数（filter=字段值JSON, op=操作符JSON）
                'filter' => $get['filter'] ?? '{}',
                'op' => $get['op'] ?? '{}',
            ]);
            $this->result($result);
        }
        return $this->fetch();
    }

    /**
     * 搜索用户（用于添加白名单时校验并回填用户信息）
     */
    public function searchUser()
    {
        list($keyword) = $this->request->getMore([
            ['keyword', ''],
        ], true);

        $result = $this->service->searchUser(trim($keyword));
        $this->result($result);
    }

    /**
     * 新增/更新白名单
     */
    public function add()
    {
        list($uid, $skipSteps, $remark) = $this->request->postMore([
            ['uid', 0],
            ['skip_steps', 0],
            ['remark', ''],
        ], true);

        $result = $this->service->save(
            (int)$uid,
            (int)$skipSteps,
            trim($remark),
            (int)$this->adminId
        );
        $this->result($result);
    }

    /**
     * 移除白名单
     */
    public function remove()
    {
        list($uid) = $this->request->postMore([
            ['uid', 0],
        ], true);

        $result = $this->service->remove((int)$uid);
        $this->result($result);
    }
}
