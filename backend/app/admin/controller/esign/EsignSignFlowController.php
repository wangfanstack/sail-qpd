<?php

namespace app\admin\controller\esign;

use app\admin\controller\BaseController;
use app\admin\service\esign\EsignSignFlowService;
use DI\Attribute\Inject;

/**
 * 电子签署后台控制器
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §17
 *
 * ⚠️ 每个路由都必须在 `system_menus` 登记路由 name（权限码），否则 `AuthRoleCheck` 会拒绝访问；
 *    其中 `flow/idcard`（身份证号明文）与 `flow/file`（已签文件）**建议单独授权**给极少数角色。
 */
class EsignSignFlowController extends BaseController
{
    #[Inject]
    protected EsignSignFlowService $service;

    /**
     * 签署记录列表 / 页面
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $this->result($this->service->getFlowList([
                'page'   => max(1, (int)($get['page'] ?? 1)),
                'limit'  => min(100, max(1, (int)($get['limit'] ?? 15))),
                // 框架搜索表单提交：filter/op 为 JSON 字符串
                'filter' => $get['filter'] ?? '{}',
                'op'     => $get['op'] ?? '{}',
                'env'    => trim($get['env'] ?? ''),
            ]));
        }
        return $this->fetch();
    }

    /**
     * 签署详情（含回调流水）
     */
    public function detail()
    {
        list($id) = $this->request->getMore([
            ['id', 0],
        ], true);
        $this->result($this->service->getFlowDetail((int)$id));
    }

    /**
     * 重新发起（失败 / 过期 / 已撤销 / 创建中）
     */
    public function reissue()
    {
        list($id) = $this->request->postMore([
            ['id', 0],
        ], true);
        $this->result($this->service->reissue((int)$id));
    }

    /**
     * 主动对账
     */
    public function reconcile()
    {
        list($id) = $this->request->postMore([
            ['id', 0],
        ], true);
        $this->result($this->service->reconcile((int)$id));
    }

    /**
     * 查看已签文件（独立权限码 + 强制审计）
     */
    public function file()
    {
        list($id) = $this->request->getMore([
            ['id', 0],
        ], true);
        $this->result($this->service->viewFile(
            (int)$id,
            (int)$this->adminId,
            (string)$this->adminName,
            (string)$this->request->getRealIp()
        ));
    }

    /**
     * 查看身份证号明文（**独立权限码 + 强制审计**）
     */
    public function idcard()
    {
        list($keyword) = $this->request->getMore([
            ['keyword', ''],
        ], true);
        $this->result($this->service->viewIdCard(
            (string)$keyword,
            (int)$this->adminId,
            (string)$this->adminName,
            (string)$this->request->getRealIp()
        ));
    }

    /**
     * 重签进度列表 / 页面
     */
    public function resign()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $this->result($this->service->getResignList([
                'page'   => max(1, (int)($get['page'] ?? 1)),
                'limit'  => min(100, max(1, (int)($get['limit'] ?? 15))),
                'filter' => $get['filter'] ?? '{}',
                'op'     => $get['op'] ?? '{}',
            ]));
        }
        return $this->fetch();
    }

    /**
     * 重签进度看板
     */
    public function resignStats()
    {
        $this->result($this->service->getResignStats());
    }

    /**
     * 批量标记待重签
     *
     * `dry_run=1` 仅预览命中数与样本，**不写入**；正式执行前必须先预演并人工核对。
     */
    public function resignMark()
    {
        list($dryRun, $uids, $limit) = $this->request->postMore([
            ['dry_run', 1],
            ['uids', []],
            ['limit', 5000],
        ], true);

        $this->result($this->service->markResign(
            (int)$dryRun === 1,
            (int)$limit,
            is_array($uids) ? $uids : []
        ));
    }

    /**
     * 取消重签标记
     */
    public function resignCancel()
    {
        list($uids) = $this->request->postMore([
            ['uids', []],
        ], true);
        $this->result($this->service->cancelResign(is_array($uids) ? $uids : []));
    }

    /**
     * 协议豁免名单 / 页面
     */
    public function exempt()
    {
        if ($this->request->isAjax()) {
            $get = $this->request->get();
            $this->result($this->service->getExemptList([
                'page'   => max(1, (int)($get['page'] ?? 1)),
                'limit'  => min(100, max(1, (int)($get['limit'] ?? 15))),
                'filter' => $get['filter'] ?? '{}',
                'op'     => $get['op'] ?? '{}',
            ]));
        }
        return $this->fetch();
    }

    /**
     * 设置 / 取消豁免（写审计 + 清门禁缓存）
     */
    public function exemptSet()
    {
        list($user, $uid, $exempt) = $this->request->postMore([
            ['user', ''],
            ['uid', 0],
            ['exempt', 1],
        ], true);
        // 兼容旧前端（仅传 uid）与新前端（传 user：用户ID 或 用户编号）
        $target = trim((string)$user);
        if ($target === '') {
            $target = (string)(int)$uid;
        }
        $this->result($this->service->setExempt(
            $target,
            (int)$exempt === 1,
            (int)$this->adminId,
            (string)$this->adminName,
            (string)$this->request->getRealIp()
        ));
    }

    /**
     * 刷新模板缓存（运营改模板后必点）
     */
    public function templateRefresh()
    {
        $this->result($this->service->refreshTemplate());
    }

    /**
     * 查询用户（设置豁免时确认目标用户）
     */
    public function userSearch()
    {
        list($keyword) = $this->request->getMore([
            ['keyword', ''],
        ], true);
        $this->result($this->service->searchUser((string)$keyword));
    }
}
