<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\ActivityAdminService;
use app\common\service\mall\ActivityTypeService;
use DI\Attribute\Inject;

/**
 * 商城活动管理
 * 活动管理 / 商品与赠送积分关联配置 / 发放记录与重新发放 / 数据统计
 */
class ActivityController extends BaseController
{
    #[Inject]
    protected ActivityAdminService $service;

    /* ===================== 活动管理 ===================== */

    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                'name',
                ['type', 1],
                ['status', 1],
                ['sort', 0],
                ['start_time', 0],
                ['end_time', 0],
                ['max_participation', 0],
                ['remark', ''],
            ]);
            $result = $this->service->add($data);
            $this->result($result);
        }
        $this->assign('info', [
            'id' => 0,
            'name' => '',
            'type' => 1,
            'status' => 1,
            'sort' => 0,
            'start_time' => 0,
            'end_time' => 0,
            'max_participation' => 0,
            'remark' => '',
        ]);
        // 活动类型选项：来自后台数组参数 activity_type（可后台扩展，无需改代码）
        $this->assign('activity_types', ActivityTypeService::options());
        return $this->fetch();
    }

    public function edit()
    {
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        // 活动类型选项：来自后台数组参数 activity_type（编辑页仅展示，不允许修改）
        $this->assign('activity_types', ActivityTypeService::options());
        return $this->fetch();
    }

    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id',
            'name',
            ['type', 1],
            ['status', 1],
            ['sort', 0],
            ['start_time', 0],
            ['end_time', 0],
            ['max_participation', 0],
            ['remark', ''],
        ]);
        $result = $this->service->save($data);
        $this->result($result);
    }

    public function modify()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'field', 'value']);
        $result = $this->service->modify($data);
        $this->result($result);
    }

    public function delete()
    {
        $this->checkPostRequest();
        // 表格行内"删除"按钮由 common.js requestByNode 以 POST 方式请求 URL 上拼接的 ?id=xx（POST body 为空），
        // 因此不能只用 postMore 读 POST body，需与通用 CurdController::delete 保持一致用 input('id') 兼容 query 参数。
        // 仅支持逐条删除；数组入参时取首个ID，防止 (int)数组 误转为 1 导致误删。
        $id = $this->request->input('id');
        $id = is_array($id) ? (int)reset($id) : (int)$id;
        if ($id <= 0) {
            $this->result(res()->fail('参数错误：缺少活动ID'));
            return;
        }
        $result = $this->service->delete($id);
        $this->result($result);
    }

    /* ===================== 商品-积分关联配置 ===================== */

    public function goods()
    {
        if ($this->request->isAjax()) {
            $activityId = $this->request->get('activity_id', $this->request->get('id', 0));
            $list = $this->service->getGoodsList($activityId);
            $this->result($list);
        }
        $activityId = $this->request->get('activity_id', $this->request->get('id', 0));
        $this->assign('activity_id', $activityId);
        return $this->fetch();
    }

    public function goodsJson()
    {
        $list = $this->service->getGiftGoodsJson();
        $this->result($list);
    }

    public function goodsSave()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['activity_id', 'goods']);
        $result = $this->service->saveGoods($data);
        $this->result($result);
    }

    public function goodsDelete()
    {
        $this->checkPostRequest();
        // 与 delete/grantRetry 保持一致：input('id') 兼容 POST body 与 URL query 两种取参
        $id = $this->request->input('id');
        $id = is_array($id) ? (int)reset($id) : (int)$id;
        $result = $this->service->deleteGoods($id);
        $this->result($result);
    }

    /* ===================== 发放记录 ===================== */

    public function grantLog()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getGrantLogList($this->request->get());
            $this->result($list);
        }
        $activityId = $this->request->get('activity_id', $this->request->get('id', 0));
        $this->assign('activity_id', $activityId);
        return $this->fetch();
    }

    public function grantRetry()
    {
        $this->checkPostRequest();
        // 同 delete：行内下拉菜单「重新发放」按钮由 common.js requestByNode 以 POST 请求 URL 拼接的 ?id=xx，
        // 需兼容 query 取参（postMore 只读 POST body 会取不到）
        $id = $this->request->input('id');
        $id = is_array($id) ? (int)reset($id) : (int)$id;
        $result = $this->service->retryGrant($id);
        $this->result($result);
    }

    /* ===================== 学习课程送积分发放记录（type=3） ===================== */

    public function learnGrantLog()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getLearnGrantLogList($this->request->get());
            $this->result($list);
        }
        $activityId = $this->request->get('activity_id', $this->request->get('id', 0));
        $this->assign('activity_id', $activityId);
        return $this->fetch();
    }

    public function learnGrantRetry()
    {
        $this->checkPostRequest();
        // 同 grantRetry：行内按钮为"POST + URL query"形态，取参需兼容 query
        $id = $this->request->input('id');
        $id = is_array($id) ? (int)reset($id) : (int)$id;
        $result = $this->service->retryLearnGrant($id);
        $this->result($result);
    }

    /* ===================== 数据统计 ===================== */

    public function statistics()
    {
        if ($this->request->isAjax()) {
            $data = $this->service->statistics();
            $this->result($data);
        }
        return $this->fetch();
    }
}
