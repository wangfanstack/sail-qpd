<?php


namespace app\admin\service\user;

use app\admin\service\BaseService;
use app\common\exceptions\AppException;
use app\common\model\user\UserMarketChangeLog;
use app\common\model\user\UserRelation;
use app\common\model\Users;
use app\admin\traits\CurdService;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class MarketChangeLogService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserMarketChangeLog();
        $this->isPage = true;
    }

    /**
     * 市场轮换日志列表（平台级运营日志，全量可见，无数据级权限约束）
     * @param array $data
     * @return \app\common\service\CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        // 用户关键字搜索字段（支持 ID / username），映射到对应的用户ID列
        $userSearchFields = [
            'referral_search' => 'referral_id',
            'old_search'      => 'old_uid',
            'new_search'      => 'new_uid',
        ];
        list($page, $limit, $where, $excludes) = $this->model->buildTableParames($data, array_keys($userSearchFields));
        foreach ($userSearchFields as $searchField => $idField) {
            if (isset($excludes[$searchField]) && $excludes[$searchField] !== '') {
                $where[] = [$idField, 'IN', $this->resolveUserIds(trim((string)$excludes[$searchField]))];
            }
        }
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        // 主查询保持单表分页，仅对当前页出现的用户ID做一次 IN 查询（命中 users 主键索引）补全 username
        return res()->success($this->fillUsernames($result));
    }

    /**
     * 撤回轮换数据（支持单个/多个ID，事务保证一致性，幂等）
     * 恢复逻辑：被替换用户回到原市场(old_area)并还原更换次数；新用户回到市场3并还原更换次数。
     * 仅允许撤回 result=1 且未撤回(rollback_status=0)的记录，且当前数据与轮换后状态一致才执行，
     * 避免被后续轮换/变更影响的数据被误撤。
     * @param int|string|array $ids 日志ID（逗号分隔或数组）
     * @return \app\common\service\CHttpResponse
     */
    public function rollback($ids)
    {
        $ids = is_array($ids) ? $ids : explode(',', (string)$ids);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($v) {
            return $v > 0;
        })));
        if (!$ids) {
            return res()->fail('参数错误：缺少有效的日志ID');
        }
        // 只取成功且未撤回的日志（软删除自动过滤）
        $logs = $this->model->whereIn('id', $ids)->where('result', 1)->where('rollback_status', 0)->select();
        $successCount = 0;
        $failMessages = [];
        foreach ($logs as $log) {
            $ret = $this->rollbackOne($log);
            if ($ret['success']) {
                $successCount++;
            } else {
                $failMessages[] = "日志#{$log['id']}：{$ret['msg']}";
            }
        }
        $skipCount = count($ids) - count($logs);
        if ($skipCount > 0) {
            $failMessages[] = "{$skipCount}条记录不存在、已撤回或为失败记录，已跳过";
        }
        if ($successCount > 0) {
            return res()->success(null, '撤回成功 ' . $successCount . ' 条' . ($failMessages ? '；' . implode('；', $failMessages) : ''));
        }
        return res()->fail($failMessages ? implode('；', $failMessages) : '未找到可撤回的轮换记录');
    }

    /**
     * 撤回单条轮换记录（事务内执行）
     * @param UserMarketChangeLog $log
     * @return array ['success' => bool, 'msg' => string]
     */
    private function rollbackOne(UserMarketChangeLog $log): array
    {
        $oldUid = (int)$log['old_uid'];
        $newUid = (int)$log['new_uid'];
        $oldArea = (int)$log['old_area'];
        $oldMarkChange = (int)$log['old_mark_change'];
        // 成功记录的 new_mark_change 为轮换后值（=轮换前+1），撤回时还原需 -1
        $newMarkChangeAfter = (int)$log['new_mark_change'];

        Db::startTrans();
        try {
            $urModel = new UserRelation();
            $oldRow = $urModel->where('uid', $oldUid)->find();
            $newRow = $urModel->where('uid', $newUid)->find();
            if (!$oldRow || !$newRow) {
                throw new AppException('用户关系记录缺失，无法撤回');
            }
            // 防误撤校验：当前数据必须仍是轮换后的状态（未被后续轮换/变更影响）
            if ((int)$oldRow['mark_area'] !== 3) {
                throw new AppException('被替换用户当前不在市场3，疑似已被后续轮换变更');
            }
            if ((int)$newRow['mark_area'] !== $oldArea) {
                throw new AppException('新用户当前市场与轮换记录不一致，疑似已被后续轮换变更');
            }
            if ((int)$oldRow['mark_change'] !== $oldMarkChange + 1) {
                throw new AppException('被替换用户更换次数与轮换记录不一致，疑似已被后续变更');
            }
            if ((int)$newRow['mark_change'] !== $newMarkChangeAfter) {
                throw new AppException('新用户更换次数与轮换记录不一致，疑似已被后续变更');
            }

            $now = msectime();
            // 被替换用户：回到原市场位置，更换次数还原
            $urModel->where('uid', $oldUid)->update([
                'mark_area'        => $oldArea,
                'mark_change'      => $oldMarkChange,
                'mark_change_time' => $now,
            ]);
            // 新用户：回到市场3，更换次数还原
            $urModel->where('uid', $newUid)->update([
                'mark_area'        => 3,
                'mark_change'      => $newMarkChangeAfter - 1,
                'mark_change_time' => $now,
            ]);
            // 乐观锁更新日志状态，防止并发重复撤回
            $upd = $this->model->where('id', $log['id'])->where('rollback_status', 0)->update([
                'rollback_status' => 1,
                'rollback_time'   => $now,
                'update_time'     => $now,
            ]);
            if (!$upd) {
                throw new AppException('日志状态已变更，撤回失败');
            }
            Db::commit();
            return ['success' => true, 'msg' => ''];
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog('撤回市场轮换失败', $e);
            return ['success' => false, 'msg' => $e->getMessage()];
        }
    }

    /**
     * 用户关键字 → 候选uid集合
     * 纯数字关键字额外按ID精确匹配；任意关键字均按 username 模糊反查 users.id
     * @param string $kw
     * @return array
     */
    private function resolveUserIds(string $kw): array
    {
        $ids = [];
        if ($kw !== '' && ctype_digit($kw)) {
            $ids[] = (int)$kw;
        }
        $escaped = addcslashes($kw, '%_');
        foreach ((new Users())->where('username', 'LIKE', "%{$escaped}%")->column('id') as $uid) {
            $ids[] = (int)$uid;
        }
        $ids = array_values(array_unique(array_filter($ids, function ($v) {
            return $v > 0;
        })));
        // IN 空集合直接查不到，用 0 占位保证条件合法
        return $ids ?: [0];
    }

    /**
     * 为列表记录批量填充 referral_username / old_username / new_username
     * @param \think\Paginator|\think\Collection $result 分页器或模型集合
     * @return \think\Paginator|\think\Collection
     */
    private function fillUsernames($result)
    {
        $items = $result instanceof \think\Paginator ? $result->getCollection() : $result;
        if ($items->isEmpty()) {
            return $result;
        }
        $uidSet = [];
        foreach ($items as $item) {
            foreach (['referral_id', 'old_uid', 'new_uid'] as $field) {
                $uid = (int)$item->getAttr($field);
                if ($uid > 0) {
                    $uidSet[$uid] = true;
                }
            }
        }
        $usernameMap = [];
        if ($uidSet) {
            $usernameMap = (new Users())->whereIn('id', array_keys($uidSet))->column('username', 'id');
        }
        foreach ($items as $item) {
            $item->setAttr('referral_username', $usernameMap[(int)$item->getAttr('referral_id')] ?? '');
            $item->setAttr('old_username', $usernameMap[(int)$item->getAttr('old_uid')] ?? '');
            $item->setAttr('new_username', $usernameMap[(int)$item->getAttr('new_uid')] ?? '');
        }
        return $result;
    }
}
