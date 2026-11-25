<?php

namespace app\admin\service\mall;

use app\admin\service\BaseService;
use app\common\model\mall\MallActivity;
use app\common\service\mall\MallActivityPointService;
use app\common\model\mall\MallActivityGoods;
use app\common\model\mall\MallActivityGrantLog;
use app\common\model\mall\MallActivityLearnGrantLog;
use app\common\model\mall\MallGoods;
use app\common\model\mall\MallOrder;
use app\common\service\mall\ActivityTypeService;
use think\facade\Db;

/**
 * 商城活动 - 后台业务服务
 * 涵盖：活动 CRUD（状态/有效期）、商品-积分关联配置、发放记录（订单维度）、
 *       学习课程送积分记录（type=3，用户维度）、数据统计
 */
class ActivityAdminService extends BaseService
{
    /** @var MallActivity */
    protected $activityModel;
    /** @var MallActivityGoods */
    protected $goodsModel;
    /** @var MallActivityGrantLog */
    protected $logModel;
    /** @var MallActivityLearnGrantLog */
    protected $learnLogModel;

    public function __construct()
    {
        $this->model = $this->activityModel = new MallActivity();
        $this->goodsModel = new MallActivityGoods();
        $this->logModel = new MallActivityGrantLog();
        $this->learnLogModel = new MallActivityLearnGrantLog();
    }

    /* ===================== 活动管理 ===================== */

    public function getList($data)
    {
        list($page, $limit, $where) = $this->activityModel->buildTableParames($data);

        $model = $this->activityModel->where($where)->whereNull('del_time');

        if (!empty($data['name'])) {
            $model->where('name', 'like', '%' . $data['name'] . '%');
        }
        if (isset($data['status']) && $data['status'] !== '' && $data['status'] !== null) {
            $model->where('status', (int)$data['status']);
        }
        if (!empty($data['start_time']) && !empty($data['end_time'])) {
            $model->whereBetween('create_time', [(int)$data['start_time'], (int)$data['end_time']]);
        }

        // 注意：模型 paginate 的签名为 paginate($listRows, $simple, $config)，
        // 第 2 参数是"简洁模式"而非字段；传字段（如 '*'）会被当作简洁模式导致 total 恒为 null（前端显示"共 0 条"）。
        $list = $model->order('sort', 'desc')->order('id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);

        return res()->success($this->fillActivityItems($list));
    }

    /**
     * 补全活动列表展示字段（活动类型/状态/是否在有效期/关联商品数）
     * 注意：分页对象 items() 返回的是数组副本，改动不会写回，必须经 getCollection()/setAttr()/setCollection() 处理。
     * @param mixed $list
     * @return mixed
     */
    private function fillActivityItems($list)
    {
        if (!$list || !method_exists($list, 'getCollection')) {
            return $list;
        }
        $items = $list->getCollection();
        if ($items->isEmpty()) {
            return $list;
        }

        // 关联商品数：按活动分组一次统计，避免逐行 count
        $activityIds = array_filter($items->column('id'));
        $goodsCountMap = [];
        if ($activityIds) {
            $countRows = (new MallActivityGoods())
                ->whereIn('activity_id', $activityIds)
                ->whereNull('del_time')
                ->field('activity_id, COUNT(*) as cnt')
                ->group('activity_id')
                ->select()
                ->toArray();
            $goodsCountMap = array_column($countRows, 'cnt', 'activity_id');
        }

        $now = msectime();
        foreach ($items as $item) {
            $status = (int)$item->getAttr('status');
            $startTime = (int)$item->getAttr('start_time');
            $endTime = (int)$item->getAttr('end_time');
            // 时间维度状态【1=未开始、2=进行中、3=已过期】：仅按时间判定，与启用状态解耦，
            // 供列表"状态"列区分"未开始"与"已过期"（此前未开始的活动会落展示模板 else 分支被误显示为已过期）
            $timeStatus = 3;
            if ($startTime > $now) {
                $timeStatus = 1;
            } elseif ($endTime >= $now) {
                $timeStatus = 2;
            }
            $item->setAttr('type_name', ActivityTypeService::name((int)$item->getAttr('type')));
            $item->setAttr('status_name', MallActivity::STATUS_MAP[$status] ?? '');
            // time_valid：有效期内且启用（保持既有语义）
            $item->setAttr('time_valid', ($timeStatus === 2 && $status === MallActivity::STATUS_ON) ? 1 : 0);
            $item->setAttr('time_status', $timeStatus);
            $item->setAttr('goods_count', (int)($goodsCountMap[(int)$item->getAttr('id')] ?? 0));
        }
        if (method_exists($list, 'setCollection')) {
            $list->setCollection($items);
        }

        return $list;
    }

    public function getInfo($id)
    {
        $info = $this->activityModel->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('活动不存在');
        }
        $info = $info->toArray();
        $info['type_name'] = ActivityTypeService::name((int)$info['type']);
        $info['goods_list'] = $this->getGoodsListData($id);
        return res()->success(compact('info'));
    }

    public function add($data)
    {
        try {
            $data = $this->fillActivityData($data);
            if (($err = $this->validateActivityData($data)) !== null) {
                return res()->fail($err);
            }
            $data['create_time'] = msectime();
            $data['update_time'] = msectime();
            $id = $this->activityModel->insertAuto($data);
            if (!$id) {
                return res()->fail('添加失败');
            }
            return res()->success(['id' => $id], '添加成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function save($data)
    {
        try {
            $id = (int)($data['id'] ?? 0);
            $info = $this->activityModel->whereNull('del_time')->find($id);
            if (empty($info)) {
                return res()->fail('活动不存在');
            }
            $data = $this->fillActivityData($data);
            if (($err = $this->validateActivityData($data)) !== null) {
                return res()->fail($err);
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
     * 修改活动字段（状态/排序等）
     */
    public function modify($data)
    {
        $allowFields = ['status', 'sort'];
        if (!in_array($data['field'], $allowFields, true)) {
            return res()->fail('不允许修改该字段');
        }
        $info = $this->activityModel->whereNull('del_time')->find($data['id']);
        if (empty($info)) {
            return res()->fail('活动不存在');
        }
        $info->save([$data['field'] => $data['value']]);
        return res()->success(null, '操作成功');
    }

    public function delete($id)
    {
        $info = $this->activityModel->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('活动不存在');
        }
        Db::startTrans();
        try {
            // 软删除活动
            $info->save(['del_time' => msectime(), 'status' => MallActivity::STATUS_OFF]);
            // 物理删除其商品配置（原生查询，避免软删除残留持续占用唯一键 uk_activity_goods）
            Db::name('mall_activity_goods')->where('activity_id', $id)->delete();
            Db::commit();
            return res()->success(null, '删除成功');
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('删除失败');
        }
    }

    /**
     * 校验活动表单数据（名称 + 有效期）
     * 有效期必须完整且"开始 < 结束"，否则活动永远不会生效（发放查询条件为 start<=now<=end）
     * @param array $data 已规范化的数据（毫秒时间戳）
     * @return string|null 错误信息，null 表示校验通过
     */
    private function validateActivityData(array $data): ?string
    {
        if (trim((string)($data['name'] ?? '')) === '') {
            return '活动名称不能为空';
        }
        if (!ActivityTypeService::isValid((int)($data['type'] ?? 0))) {
            return '活动类型未配置或已停用，请先在后台数组参数[activity_type]中配置后再保存';
        }
        if ((int)($data['start_time'] ?? 0) <= 0 || (int)($data['end_time'] ?? 0) <= 0) {
            return '请填写活动的开始时间与结束时间';
        }
        if ((int)$data['end_time'] <= (int)$data['start_time']) {
            return '结束时间必须大于开始时间';
        }
        return null;
    }

    /**
     * 规范化活动表单数据（有效期 ms 时间戳）
     */
    private function fillActivityData($data): array
    {
        $data['type'] = (int)($data['type'] ?? MallActivity::TYPE_BUY_GIFT_POINT);
        $data['status'] = (int)($data['status'] ?? MallActivity::STATUS_ON);
        $data['sort'] = (int)($data['sort'] ?? 0);
        $data['start_time'] = $this->toMs($data['start_time'] ?? 0);
        $data['end_time'] = $this->toMs($data['end_time'] ?? 0);
        $data['max_participation'] = max(0, (int)($data['max_participation'] ?? 0));
        $data['remark'] = (string)($data['remark'] ?? '');
        // 不参与直接写入的字段剔除
        unset($data['id'], $data['goods_list'], $data['create_time'], $data['update_time'], $data['del_time']);
        return $data;
    }

    /**
     * 将时间统一为毫秒时间戳（支持 Y-m-d H:i:s 字符串或毫秒数值）
     */
    private function toMs($value): int
    {
        if (empty($value)) {
            return 0;
        }
        if (is_numeric($value)) {
            $v = (int)$value;
            // 秒级时间戳（10位）转毫秒
            return $v < 1e12 ? $v * 1000 : $v;
        }
        $ts = strtotime($value);
        return $ts === false ? 0 : $ts * 1000;
    }

    /* ===================== 商品-积分关联配置 ===================== */

    /**
     * 可选商品礼包 JSON（供配置弹窗下拉/列表）
     * 注意：商品类型重构后礼包不再占用 type 枚举（旧 type=2/3 已迁移为 type=0 + is_gift=1），
     * 必须按 is_gift=1 过滤（与商品列表 gift=1 口径一致，见改造计划决策8），否则查询结果恒为空。
     */
    public function getGiftGoodsJson()
    {
        $list = (new MallGoods())
            ->where('is_gift', 1)
            ->where('status', 1)
            ->whereNull('del_time')
            ->field('id,name,image')
            ->order('sort', 'desc')
            ->order('id', 'desc')
            ->select()
            ->toArray();
        return res()->success($list);
    }

    public function getGoodsList($activityId)
    {
        $list = $this->getGoodsListData($activityId);
        return res()->success($list);
    }

    private function getGoodsListData($activityId): array
    {
        return $this->goodsModel
            ->where('activity_id', $activityId)
            ->whereNull('del_time')
            ->field('id,activity_id,goods_id,goods_name,coin_id,point')
            ->order('id', 'asc')
            ->select()
            ->toArray();
    }

    /**
     * 保存某活动的全部商品配置（先清后插）
     */
    public function saveGoods($data)
    {
        $activityId = (int)($data['activity_id'] ?? 0);
        $goodsList = $data['goods'] ?? [];
        if (empty($activityId)) {
            return res()->fail('活动ID缺失');
        }
        $activity = $this->activityModel->whereNull('del_time')->find($activityId);
        if (empty($activity)) {
            return res()->fail('活动不存在');
        }
        if (!is_array($goodsList)) {
            return res()->fail('商品配置格式错误');
        }

        Db::startTrans();
        try {
            // 物理删除旧配置：配置表唯一键 uk_activity_goods(activity_id,goods_id) 不含 del_time，
            // 且模型链式 delete() 在软删除模型上空转（静默失败），必须用原生查询确保真正删除，
            // 否则旧记录持续占用唯一键，重插同一商品将报 Duplicate entry。
            Db::name('mall_activity_goods')->where('activity_id', $activityId)->delete();
            $goodsModel = new MallGoods();
            $savedGoodsIds = []; // 同一请求内重复提交同一商品时仅保留首条，避免唯一键冲突
            foreach ($goodsList as $g) {
                $goodsId = (int)($g['goods_id'] ?? 0);
                $point = (float)($g['point'] ?? 0);
                $coinId = (int)($g['coin_id'] ?? MallActivityGoods::DEFAULT_COIN_ID);
                if ($goodsId <= 0 || $point <= 0 || isset($savedGoodsIds[$goodsId])) {
                    continue;
                }
                // 仅允许配置存在的礼包商品（is_gift=1），避免保存出永远无法发分的无效配置
                $goods = $goodsModel->where('id', $goodsId)->whereNull('del_time')->find();
                if (empty($goods) || (int)$goods['is_gift'] !== 1) {
                    Db::rollback();
                    return res()->fail('商品(ID:' . $goodsId . ')不存在或不是商品礼包，无法配置');
                }
                $savedGoodsIds[$goodsId] = true;
                $this->goodsModel->insertAuto([
                    'activity_id' => $activityId,
                    'goods_id' => $goodsId,
                    'goods_name' => (string)$goods['name'],
                    'coin_id' => $coinId,
                    'point' => $point,
                    'create_time' => msectime(),
                    'update_time' => msectime(),
                ]);
            }
            Db::commit();
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    public function deleteGoods($id)
    {
        $info = $this->goodsModel->where('id', $id)->whereNull('del_time')->find();
        if (empty($info)) {
            return res()->fail('配置不存在');
        }
        // 物理删除：软删除会持续占用唯一键 uk_activity_goods，导致该商品无法重新配置
        Db::name('mall_activity_goods')->where('id', $id)->delete();
        return res()->success(null, '删除成功');
    }

    /* ===================== 发放记录 ===================== */

    public function getGrantLogList($data)
    {
        // 台账表只存 order_id（无订单号列），故将 order_sn 排除出通用筛选，单独转换为订单ID条件
        list($page, $limit, $where, $excludes) = $this->logModel->buildTableParames($data, ['order_sn']);

        $model = $this->logModel->where($where)->whereNull('del_time');

        if (!empty($data['activity_id'])) {
            $model->where('activity_id', (int)$data['activity_id']);
        }
        if (!empty($data['username'])) {
            $model->where('username', 'like', '%' . $data['username'] . '%');
        }
        if (isset($data['status']) && $data['status'] !== '' && $data['status'] !== null) {
            $model->where('status', (int)$data['status']);
        }

        // 按订单号筛选：先按订单号定位订单，再以订单ID集合过滤台账；无匹配时用 -1 占位保证分页结构一致
        $orderSn = trim((string)($excludes['order_sn'] ?? ($data['order_sn'] ?? '')));
        if ($orderSn !== '') {
            $orderIds = (new MallOrder())
                ->where('order_sn', 'like', '%' . $orderSn . '%')
                ->whereNull('del_time')
                ->limit(2000)
                ->column('id');
            $model->whereIn('order_id', $orderIds ?: [-1]);
        }

        // 注意：模型 paginate 的签名为 paginate($listRows, $simple, $config)，
        // 第 2 参数是"简洁模式"而非字段；传字段（如 '*'）会被当作简洁模式导致 total 恒为 null（前端显示"共 0 条"）。
        $list = $model->order('id', 'desc')->paginate(['list_rows' => $limit, 'page' => $page]);

        return res()->success($this->fillGrantLogItems($list));
    }

    /**
     * 补全发放记录列表的展示字段
     *  - order_sn：按 order_id 关联订单表补充订单号（台账不冗余，避免订单号变更后不一致）
     *  - goods_name：台账未冗余商品名的历史数据按 goods_id 回填，修复"商品信息为空"
     *  - status_name / coin_name：状态与币种名称
     * 注意：分页对象 items() 返回的是数组副本，改动不会写回，必须经 getCollection()/setAttr()/setCollection() 处理。
     * @param mixed $list
     * @return mixed
     */
    private function fillGrantLogItems($list)
    {
        if (!$list || !method_exists($list, 'getCollection')) {
            return $list;
        }
        $items = $list->getCollection();
        if ($items->isEmpty()) {
            return $list;
        }

        $orderIds = array_filter($items->column('order_id'));
        $goodsIds = array_filter($items->column('goods_id'));
        $orderSnMap = $orderIds ? (new MallOrder())->whereIn('id', $orderIds)->column('order_sn', 'id') : [];
        $goodsNameMap = $goodsIds ? (new MallGoods())->whereIn('id', $goodsIds)->column('name', 'id') : [];

        foreach ($items as $item) {
            $item->setAttr('order_sn', $orderSnMap[(int)$item->getAttr('order_id')] ?? '');
            if (empty($item->getAttr('goods_name'))) {
                $item->setAttr('goods_name', $goodsNameMap[(int)$item->getAttr('goods_id')] ?? '');
            }
            $item->setAttr('status_name', MallActivityGrantLog::STATUS_MAP[(int)$item->getAttr('status')] ?? '');
            $item->setAttr('coin_name', $this->coinName((int)$item->getAttr('coin_id')));
        }
        if (method_exists($list, 'setCollection')) {
            $list->setCollection($items);
        }

        return $list;
    }

    public function retryGrant($logId)
    {
        try {
            $result = (new MallActivityPointService())->retryGrant((int)$logId);
            return $result['code'] ? res()->success(null, $result['msg']) : res()->fail($result['msg']);
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('重试失败');
        }
    }

    /* ===================== 学习课程送积分发放记录（type=3 / 用户维度） ===================== */

    /**
     * 学习送积分发放记录列表
     * 台账为"用户维度 + 全局唯一"，无订单号列，故不支持订单号筛选，其余筛选沿用通用约定。
     */
    public function getLearnGrantLogList($data)
    {
        list($page, $limit, $where) = $this->learnLogModel->buildTableParames($data);

        $model = $this->learnLogModel->where($where)->whereNull('del_time');

        if (!empty($data['activity_id'])) {
            $model->where('activity_id', (int)$data['activity_id']);
        }
        if (!empty($data['username'])) {
            $model->where('username', 'like', '%' . $data['username'] . '%');
        }
        if (isset($data['status']) && $data['status'] !== '' && $data['status'] !== null) {
            $model->where('status', (int)$data['status']);
        }

        // 注意：模型 paginate 的签名为 paginate($listRows, $simple, $config)，
        // 第 2 参数是"简洁模式"而非字段；传字段（如 '*'）会被当作简洁模式导致 total 恒为 null（前端显示"共 0 条"）。
        $list = $model->order('id', 'desc')->paginate(['list_rows' => $limit, 'page' => $page]);

        return res()->success($this->fillLearnGrantLogItems($list));
    }

    /**
     * 补全学习送积分列表的展示字段（状态名/币种名/活动类型名）
     * 注意：分页对象 items() 返回副本，必须经 getCollection()/setAttr()/setCollection() 回写。
     * @param mixed $list
     * @return mixed
     */
    private function fillLearnGrantLogItems($list)
    {
        if (!$list || !method_exists($list, 'getCollection')) {
            return $list;
        }
        $items = $list->getCollection();
        if ($items->isEmpty()) {
            return $list;
        }

        $activityIds = array_filter($items->column('activity_id'));
        $activityTypeMap = $activityIds
            ? (new MallActivity())->whereIn('id', $activityIds)->column('type', 'id')
            : [];

        foreach ($items as $item) {
            $type = (int)($activityTypeMap[(int)$item->getAttr('activity_id')] ?? 0);
            $item->setAttr('activity_type_name', $type > 0 ? ActivityTypeService::name($type) : '');
            $item->setAttr('status_name', MallActivityLearnGrantLog::STATUS_MAP[(int)$item->getAttr('status')] ?? '');
            $item->setAttr('coin_name', $this->coinName((int)$item->getAttr('coin_id')));
        }
        if (method_exists($list, 'setCollection')) {
            $list->setCollection($items);
        }

        return $list;
    }

    /**
     * 后台「重新发放」：学习送积分失败台账重试
     * @param mixed $logId 台账ID
     * @return mixed
     */
    public function retryLearnGrant($logId)
    {
        try {
            $result = (new MallActivityPointService())->retryLearnGrant((int)$logId);
            return $result['code'] ? res()->success(null, $result['msg']) : res()->fail($result['msg']);
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('重试失败');
        }
    }

    private function coinName(int $coinId): string
    {
        static $map = null;
        if ($map === null) {
            $map = (new \app\common\model\system\SystemCoin())->column('name_cn', 'id');
        }
        return $map[$coinId] ?? ('币' . $coinId);
    }

    /* ===================== 数据统计 ===================== */

    public function statistics()
    {
        $now = msectime();
        $dayAgo30 = $now - 30 * 24 * 3600 * 1000;

        // 汇总
        $totalActivities = $this->activityModel->whereNull('del_time')->count();
        $activeActivities = $this->activityModel
            ->whereNull('del_time')
            ->where('status', MallActivity::STATUS_ON)
            ->where('start_time', '<=', $now)
            ->where('end_time', '>=', $now)
            ->count();
        // 累计赠送积分/失败笔数：统一口径 = 订单维度台账 + 学习送积分台账（type=3）
        $totalGrant = (float)$this->logModel->where('status', MallActivityGrantLog::STATUS_SUCCESS)->whereNull('del_time')->sum('point')
            + (float)$this->learnLogModel->where('status', MallActivityLearnGrantLog::STATUS_SUCCESS)->whereNull('del_time')->sum('point');
        $totalOrders = $this->logModel->where('status', MallActivityGrantLog::STATUS_SUCCESS)->whereNull('del_time')->count('DISTINCT order_id');
        $failCount = $this->logModel->where('status', MallActivityGrantLog::STATUS_FAIL)->whereNull('del_time')->count()
            + $this->learnLogModel->where('status', MallActivityLearnGrantLog::STATUS_FAIL)->whereNull('del_time')->count();
        // 学习送积分成功人数（该链路每位用户只发一次，成功台账条数即人数）
        $totalLearnUsers = $this->learnLogModel->where('status', MallActivityLearnGrantLog::STATUS_SUCCESS)->whereNull('del_time')->count();

        // 按活动维度（订单维度台账 + 学习送积分台账合并，同一活动的笔数与积分相加）
        $orderByActivity = $this->logModel
            ->alias('l')
            ->join(['mall_activity' => 'a'], 'a.id = l.activity_id')
            ->where('l.status', MallActivityGrantLog::STATUS_SUCCESS)
            ->whereNull('l.del_time')
            ->group('l.activity_id')
            ->field('l.activity_id, a.name as activity_name, COUNT(*) as grant_count, SUM(l.point) as total_point')
            ->select()
            ->toArray();
        $learnByActivity = $this->learnLogModel
            ->alias('l')
            ->join(['mall_activity' => 'a'], 'a.id = l.activity_id')
            ->where('l.status', MallActivityLearnGrantLog::STATUS_SUCCESS)
            ->whereNull('l.del_time')
            ->group('l.activity_id')
            ->field('l.activity_id, a.name as activity_name, COUNT(*) as grant_count, SUM(l.point) as total_point')
            ->select()
            ->toArray();
        $merged = [];
        foreach (array_merge($orderByActivity, $learnByActivity) as $row) {
            $aid = (int)$row['activity_id'];
            if (!isset($merged[$aid])) {
                $merged[$aid] = ['activity_id' => $aid, 'activity_name' => $row['activity_name'], 'grant_count' => 0, 'total_point' => 0.0];
            }
            $merged[$aid]['grant_count'] += (int)$row['grant_count'];
            $merged[$aid]['total_point'] += (float)$row['total_point'];
        }
        usort($merged, function ($a, $b) {
            return $b['total_point'] <=> $a['total_point'];
        });
        $byActivity = array_values($merged);

        // 近30天每日发放趋势（两类台账按天合并）
        $daily = $this->logModel
            ->where('status', MallActivityGrantLog::STATUS_SUCCESS)
            ->whereNull('del_time')
            ->where('create_time', '>=', $dayAgo30)
            ->field("FROM_UNIXTIME(create_time/1000, '%Y-%m-%d') as day, SUM(point) as total")
            ->group('day')
            ->select()
            ->toArray();
        $dailyLearn = $this->learnLogModel
            ->where('status', MallActivityLearnGrantLog::STATUS_SUCCESS)
            ->whereNull('del_time')
            ->where('create_time', '>=', $dayAgo30)
            ->field("FROM_UNIXTIME(create_time/1000, '%Y-%m-%d') as day, SUM(point) as total")
            ->group('day')
            ->select()
            ->toArray();

        $dates = [];
        $amounts = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $dates[] = $d;
            $amounts[$d] = 0;
        }
        foreach (array_merge($daily, $dailyLearn) as $row) {
            if (isset($amounts[$row['day']])) {
                $amounts[$row['day']] += (float)$row['total'];
            }
        }
        $trend = ['dates' => $dates, 'amounts' => array_values($amounts)];

        return res()->success([
            'summary' => [
                'total_activities' => $totalActivities,
                'active_activities' => $activeActivities,
                'total_grant' => $totalGrant,
                'total_orders' => $totalOrders,
                'total_learn_users' => $totalLearnUsers,
                'fail_count' => $failCount,
            ],
            'by_activity' => $byActivity,
            'trend' => $trend,
        ]);
    }
}
