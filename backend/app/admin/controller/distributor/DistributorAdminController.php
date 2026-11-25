<?php

namespace app\admin\controller\distributor;

use app\admin\controller\BaseController;
use app\admin\service\distributor\DistributorAdminService;
use app\common\model\user\UserDistributor;
use DI\Attribute\Inject;

class DistributorAdminController extends BaseController
{
    #[Inject]
    protected DistributorAdminService $service;

    /**
     * 分销员申请进度列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $page = max(1, (int)($get['page'] ?? 1));
            $limit = min(100, max(1, (int)($get['limit'] ?? 10)));

            // 解析 filter 中的搜索条件（common.table.render 通过 filter + op 传参）
            $filters = json_decode((string)($get['filter'] ?? '{}'), true) ?: [];
            $status = isset($filters['status']) && $filters['status'] !== '' ? (int)$filters['status'] : null;
            $isDistributor = isset($filters['is_distributor']) && $filters['is_distributor'] !== '' ? (int)$filters['is_distributor'] : null;
            // 0 元分销员筛选（方案 §3.15）：与 DistributorAdminService::getList 参数对齐
            $isZero = isset($filters['is_zero_distributor']) && $filters['is_zero_distributor'] !== '' ? (int)$filters['is_zero_distributor'] : null;
            // keyword：仅保留显式 keyword 参数（旧调用兼容）；表格搜索改为按字段精确过滤
            $keyword = trim((string)($get['keyword'] ?? ''));

            $result = $this->service->getList([
                'page' => $page,
                'limit' => $limit,
                'status' => $status,
                'is_distributor' => $isDistributor,
                'is_zero_distributor' => $isZero,
                'keyword' => $keyword,
                // 按字段过滤：username / nick_name / mobile / create_time
                'filters' => $filters,
            ]);
            $this->result($result);
        }
        // 传递状态映射到视图
        $this->assign('statusMap', UserDistributor::STATUS_MAP);
        return $this->fetch();
    }

    /**
     * 分销员申请详情
     */
    public function detail()
    {
        list($uid) = $this->request->getMore([
            ['uid', 0],
        ], true);

        $result = $this->service->getDetail((int)$uid);
        $this->result($result);
    }

    /**
     * 手动设置用户为分销员
     */
    public function setDistributor()
    {
        list($uid) = $this->request->postMore([
            ['uid', 0],
        ], true);

        // 透传操作人 ID：用于 user_upgrade.act_uid 审计（上级自动升老板时记录是谁触发的）
        $result = $this->service->setDistributor((int)$uid, (int)$this->adminId);
        $this->result($result);
    }
}
